<?php

/*
 * This file is part of ekumanov/flarum-ext-menu-dot.
 *
 * For detailed copyright and license information, please view the
 * LICENSE file that was distributed with this source code.
 */

namespace Ekumanov\MenuDot;

use Carbon\Carbon;
use Flarum\Discussion\Discussion;
use Flarum\Extension\ExtensionManager;
use Flarum\Settings\SettingsRepositoryInterface;
use Flarum\User\User;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\Query\Builder;
use Throwable;

/**
 * Which hidden tags hold discussions with posts the member has not read yet,
 * and how many.
 *
 * "Hidden" means hidden from the All Discussions list: tags the admin marked
 * as hidden (flarum/tags), plus tags the member hid for themselves
 * (fof/follow-tags, subscription = 'hide').
 *
 * A discussion counts when, all at once:
 *  - the member can see it (the full discussion visibility scope, so private,
 *    restricted and extension-hidden discussions never leak a dot);
 *  - its last post is newer than the moment they switched the option on, than
 *    "mark all as read", and than marking that tag as read;
 *  - they have not read up to its last post;
 *  - they have not set it to "ignore" (flarum/subscriptions).
 *
 * The answer is memoised per member for the request: the user resource is
 * serialised several times in some responses (the author of every post).
 */
class HiddenTagActivity
{
    /** @var array<int, array<int, array{id: int, name: string, slug: string, color: ?string, icon: ?string, count: int}>> */
    protected array $memo = [];

    public function __construct(
        protected ConnectionInterface $db,
        protected ExtensionManager $extensions,
        protected SettingsRepositoryInterface $settings
    ) {
    }

    /**
     * Preference transformer. `true` stamps "now" server-side, so the client
     * clock never matters; an already stored timestamp is kept as it is,
     * because core sends the whole preferences object back on every save.
     */
    public static function normalisePreference(mixed $value): ?string
    {
        if ($value === true) {
            return Carbon::now()->utc()->toIso8601String();
        }

        if (is_string($value) && $value !== '') {
            try {
                $time = Carbon::parse($value)->utc();
            } catch (Throwable) {
                return null;
            }

            // A baseline in the future would only hide real activity.
            return $time->min(Carbon::now()->utc())->toIso8601String();
        }

        return null;
    }

    public function enabledFor(User $user): bool
    {
        return ! $user->isGuest()
            && $this->extensions->isEnabled('flarum-tags')
            && (bool) $this->settings->get('ekumanov-menu-dot.hidden_tags')
            && $this->baseline($user) !== null;
    }

    /**
     * Hidden tags with unread activity, by name, each with the number of
     * discussions that have unread posts. Name, slug, colour and icon come
     * along because hidden tags are usually not in the client's tag store.
     *
     * @return array<int, array{id: int, name: string, slug: string, color: ?string, icon: ?string, count: int}>
     */
    public function forUser(User $user): array
    {
        if (! $this->enabledFor($user)) {
            return [];
        }

        return $this->memo[$user->id] ??= $this->query($user);
    }

    public function forget(User $user): void
    {
        unset($this->memo[$user->id]);
    }

    protected function baseline(User $user): ?Carbon
    {
        $value = $user->getPreference('menuDotHiddenTags');

        if (! is_string($value) || $value === '') {
            return null;
        }

        try {
            return Carbon::parse($value);
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * @return int[]
     */
    protected function hiddenTagIds(User $user): array
    {
        $query = $this->db->table('tags')->where('is_hidden', true)->select('id');

        if ($this->extensions->isEnabled('fof-follow-tags')) {
            $query->union(
                $this->db->table('tag_user')
                    ->where('user_id', $user->id)
                    ->where('subscription', 'hide')
                    ->select('tag_id as id')
            );
        }

        return array_map('intval', $query->pluck('id')->all());
    }

    protected function query(User $user): array
    {
        $hidden = $this->hiddenTagIds($user);

        if (! $hidden) {
            return [];
        }

        $since = $this->baseline($user);

        if ($user->marked_all_as_read_at && $user->marked_all_as_read_at->gt($since)) {
            $since = $user->marked_all_as_read_at;
        }

        // The visibility scope runs on this query exactly once; everything else
        // is plain correlated subqueries, so no join can make a scope's
        // unqualified column ambiguous.
        $discussions = Discussion::whereVisibleTo($user)
            ->whereIn('discussions.id', fn (Builder $q) => $q
                ->select('discussion_id')
                ->from('discussion_tag')
                ->whereIn('tag_id', $hidden))
            ->where('discussions.last_posted_at', '>', $since)
            // Read to the end (or ignored): not new.
            ->whereNotExists(function (Builder $q) use ($user) {
                $q->selectRaw('1')
                    ->from('discussion_user')
                    ->whereColumn('discussion_user.discussion_id', 'discussions.id')
                    ->where('discussion_user.user_id', $user->id)
                    ->where(function (Builder $q) {
                        $q->whereColumn('discussion_user.last_read_post_number', '>=', 'discussions.last_post_number');

                        if ($this->extensions->isEnabled('flarum-subscriptions')) {
                            $q->orWhere('discussion_user.subscription', 'ignore');
                        }
                    });
            })
            // Every hidden tag the discussion is in was marked as read after
            // its last post: not new. (A discussion in two hidden tags where
            // only one was marked read still counts, under both tags: an edge
            // case not worth a second correlated query.)
            ->whereExists(function (Builder $q) use ($user, $hidden) {
                $q->selectRaw('1')
                    ->from('discussion_tag as md_dt')
                    ->whereColumn('md_dt.discussion_id', 'discussions.id')
                    ->whereIn('md_dt.tag_id', $hidden)
                    ->whereNotExists(fn (Builder $q) => $q
                        ->selectRaw('1')
                        ->from('tag_user as md_tu')
                        ->whereColumn('md_tu.tag_id', 'md_dt.tag_id')
                        ->where('md_tu.user_id', $user->id)
                        ->whereColumn('md_tu.marked_as_read_at', '>=', 'discussions.last_posted_at'));
            })
            ->select('discussions.id');

        return $this->db->table('discussion_tag')
            ->join('tags', 'tags.id', '=', 'discussion_tag.tag_id')
            ->whereIn('discussion_tag.tag_id', $hidden)
            ->whereIn('discussion_tag.discussion_id', $discussions->toBase())
            ->groupBy('tags.id', 'tags.name', 'tags.slug', 'tags.color', 'tags.icon')
            ->orderBy('tags.name')
            ->selectRaw('count(distinct '.$this->db->getTablePrefix().'discussion_tag.discussion_id) as aggregate_count')
            ->addSelect('tags.id', 'tags.name', 'tags.slug', 'tags.color', 'tags.icon')
            ->get()
            ->map(fn ($row) => [
                'id' => (int) $row->id,
                'name' => $row->name,
                'slug' => $row->slug,
                'color' => $row->color,
                'icon' => $row->icon,
                'count' => (int) $row->aggregate_count,
            ])
            ->all();
    }
}
