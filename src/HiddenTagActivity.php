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
 * The answer is memoised per loaded user object, i.e. per request: the user
 * resource can be serialised more than once in a response.
 */
class HiddenTagActivity
{
    /**
     * Keyed by the User object, not its id: this service outlives a request
     * (tests, queue workers), and each request loads its own actor, so a
     * stale answer can never be served to a later request.
     *
     * @var \WeakMap<User, array>
     */
    protected \WeakMap $memo;

    public function __construct(
        protected ConnectionInterface $db,
        protected ExtensionManager $extensions,
        protected SettingsRepositoryInterface $settings
    ) {
        $this->memo = new \WeakMap();
    }

    /**
     * Preference transformer. The preference maps tag id => the moment the
     * member switched that tag on (ISO 8601); only posts after it count, so
     * switching a tag on never lights the dot for its old discussions.
     *
     * The client sends `true` for a tag it is switching on, and the server
     * stamps "now", so the client clock never matters. Stored timestamps come
     * back as they are, because core sends the whole preferences object back
     * on every save.
     *
     * @return array<string, string>|null
     */
    public static function normalisePreference(mixed $value): ?array
    {
        if (! is_array($value)) {
            return null;
        }

        $now = Carbon::now()->utc();
        $clean = [];

        foreach ($value as $tagId => $since) {
            if (! is_numeric($tagId) || (int) $tagId <= 0) {
                continue;
            }

            if ($since === true) {
                $clean[(string) (int) $tagId] = $now->toIso8601String();
            } elseif (is_string($since) && $since !== '') {
                try {
                    // A baseline in the future would only hide real activity.
                    $clean[(string) (int) $tagId] = Carbon::parse($since)->utc()->min($now)->toIso8601String();
                } catch (Throwable) {
                    // Drop what cannot be read.
                }
            }
        }

        return $clean ?: null;
    }

    public function enabledFor(User $user): bool
    {
        return ! $user->isGuest()
            && $this->extensions->isEnabled('flarum-tags')
            && (bool) $this->settings->get('ekumanov-menu-dot.hidden_tags')
            && $this->baselines($user) !== [];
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

        return $this->memo[$user] ??= $this->query($user);
    }

    public function forget(User $user): void
    {
        unset($this->memo[$user]);
    }

    /**
     * @return array<int, Carbon> tag id => only posts after this count
     */
    protected function baselines(User $user): array
    {
        $value = $user->getPreference('menuDotHiddenTags');

        if (! is_array($value)) {
            return [];
        }

        $baselines = [];

        foreach ($value as $tagId => $since) {
            try {
                $baselines[(int) $tagId] = Carbon::parse($since);
            } catch (Throwable) {
                // Ignore what cannot be read.
            }
        }

        return $baselines;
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
        // Tags the member chose that are (still) hidden: a tag the admin later
        // shows on All Discussions simply drops out.
        $baselines = array_intersect_key($this->baselines($user), array_flip($this->hiddenTagIds($user)));

        if (! $baselines) {
            return [];
        }

        // "Mark all as read" moves every tag's baseline forward.
        if ($markedAll = $user->marked_all_as_read_at) {
            $baselines = array_map(fn (Carbon $since) => $since->max($markedAll), $baselines);
        }

        $tagIds = array_keys($baselines);
        $earliest = min($baselines);

        // The visibility scope runs on this query exactly once; everything else
        // is plain subqueries, so no join can make a scope's unqualified column
        // ambiguous.
        $discussions = Discussion::whereVisibleTo($user)
            ->whereIn('discussions.id', fn (Builder $q) => $q
                ->select('discussion_id')
                ->from('discussion_tag')
                ->whereIn('tag_id', $tagIds))
            ->where('discussions.last_posted_at', '>', $earliest)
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
            ->select('discussions.id');

        // Then per tag: newer than that tag's own baseline, and not older than
        // the moment the member marked that tag as read.
        return $this->db->table('discussion_tag as md_dt')
            ->join('discussions as md_d', 'md_d.id', '=', 'md_dt.discussion_id')
            ->join('tags as md_t', 'md_t.id', '=', 'md_dt.tag_id')
            ->whereIn('md_dt.discussion_id', $discussions->toBase())
            ->where(function (Builder $q) use ($baselines) {
                foreach ($baselines as $tagId => $since) {
                    $q->orWhere(fn (Builder $q) => $q
                        ->where('md_dt.tag_id', $tagId)
                        ->where('md_d.last_posted_at', '>', $since));
                }
            })
            ->whereNotExists(fn (Builder $q) => $q
                ->selectRaw('1')
                ->from('tag_user as md_tu')
                ->whereColumn('md_tu.tag_id', 'md_dt.tag_id')
                ->where('md_tu.user_id', $user->id)
                ->whereColumn('md_tu.marked_as_read_at', '>=', 'md_d.last_posted_at'))
            ->groupBy('md_t.id', 'md_t.name', 'md_t.slug', 'md_t.color', 'md_t.icon')
            ->orderBy('md_t.name')
            ->selectRaw('count(*) as aggregate_count')
            ->addSelect('md_t.id', 'md_t.name', 'md_t.slug', 'md_t.color', 'md_t.icon')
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
