<?php

/*
 * This file is part of ekumanov/flarum-ext-menu-dot.
 *
 * For detailed copyright and license information, please view the
 * LICENSE file that was distributed with this source code.
 */

namespace Ekumanov\MenuDot\Tests\integration;

use Carbon\Carbon;
use Flarum\Group\Group;
use Flarum\Testing\integration\RetrievesAuthorizedUsers;
use Flarum\Testing\integration\TestCase;
use Flarum\User\User;

/**
 * Cast: 2 alice (opted in on 2026-06-01), 3 bob (moderator, not opted in).
 *
 * Tags: 1 General; 2 Backstage (hidden); 3 Secret (hidden AND restricted:
 * members cannot see it); 4 Open (not hidden).
 *
 * Discussions, all by bob:
 *  1 General+Backstage, new             -> counts
 *  2 Backstage, new, alice read to end  -> not new
 *  3 Secret, new                        -> invisible to alice
 *  4 Open, new                          -> not a hidden tag
 *  5 Backstage, last post before opt-in -> too old
 *  6 Backstage, new, alice ignores it   -> not new
 *  7 Backstage, new, private            -> invisible to alice
 */
class HiddenTagActivityTest extends TestCase
{
    use RetrievesAuthorizedUsers;

    protected const ALICE = 2;
    protected const BOB = 3;

    protected function setUp(): void
    {
        parent::setUp();

        $this->extension('flarum-tags', 'flarum-subscriptions', 'flarum-flags', 'ekumanov-menu-dot');

        $optIn = '2026-06-01T00:00:00+00:00';
        $new = Carbon::parse('2026-07-01 12:00:00');
        $old = Carbon::parse('2026-05-01 12:00:00');

        $discussion = fn (int $id, Carbon $at, array $extra = []) => array_merge([
            'id' => $id, 'title' => "D$id", 'user_id' => self::BOB, 'created_at' => $old,
            'last_posted_at' => $at, 'last_post_number' => 2, 'comment_count' => 2,
            'first_post_id' => $id * 10, 'is_private' => 0,
        ], $extra);

        $this->prepareDatabase([
            User::class => [
                ['id' => self::ALICE, 'username' => 'alice', 'email' => 'alice@machine.local', 'is_email_confirmed' => 1,
                    'preferences' => json_encode(['menuDotHiddenTags' => $optIn])],
                ['id' => self::BOB, 'username' => 'bob', 'email' => 'bob@machine.local', 'is_email_confirmed' => 1],
            ],
            'group_user' => [
                ['user_id' => self::BOB, 'group_id' => Group::MODERATOR_ID],
            ],
            'tags' => [
                ['id' => 1, 'name' => 'General', 'slug' => 'general', 'position' => 0, 'is_hidden' => 0, 'is_restricted' => 0],
                ['id' => 2, 'name' => 'Backstage', 'slug' => 'backstage', 'position' => null, 'is_hidden' => 1, 'is_restricted' => 0, 'color' => '#c0392b'],
                ['id' => 3, 'name' => 'Secret', 'slug' => 'secret', 'position' => null, 'is_hidden' => 1, 'is_restricted' => 1],
                ['id' => 4, 'name' => 'Open', 'slug' => 'open', 'position' => 1, 'is_hidden' => 0, 'is_restricted' => 0],
            ],
            'discussions' => [
                $discussion(1, $new),
                $discussion(2, $new),
                $discussion(3, $new),
                $discussion(4, $new),
                $discussion(5, $old),
                $discussion(6, $new),
                $discussion(7, $new, ['is_private' => 1]),
            ],
            'posts' => array_map(fn ($id) => [
                'id' => $id * 10, 'discussion_id' => $id, 'user_id' => self::BOB, 'type' => 'comment',
                'content' => '<t><p>x</p></t>', 'number' => 1, 'created_at' => $old, 'is_private' => $id === 7 ? 1 : 0,
            ], range(1, 7)),
            'discussion_tag' => [
                ['discussion_id' => 1, 'tag_id' => 1], ['discussion_id' => 1, 'tag_id' => 2],
                ['discussion_id' => 2, 'tag_id' => 2],
                ['discussion_id' => 3, 'tag_id' => 3],
                ['discussion_id' => 4, 'tag_id' => 4],
                ['discussion_id' => 5, 'tag_id' => 2],
                ['discussion_id' => 6, 'tag_id' => 2],
                ['discussion_id' => 7, 'tag_id' => 2],
            ],
            'discussion_user' => [
                ['discussion_id' => 2, 'user_id' => self::ALICE, 'last_read_post_number' => 2],
                ['discussion_id' => 6, 'user_id' => self::ALICE, 'last_read_post_number' => 1, 'subscription' => 'ignore'],
            ],
        ]);
    }

    protected function userAttributes(int $id, int $as): array
    {
        $response = $this->send($this->request('GET', "/api/users/$id", ['authenticatedAs' => $as]));

        $this->assertEquals(200, $response->getStatusCode(), (string) $response->getBody());

        return json_decode((string) $response->getBody(), true)['data']['attributes'];
    }

    public function test_counts_only_visible_unread_new_discussions_in_hidden_tags(): void
    {
        $activity = $this->userAttributes(self::ALICE, self::ALICE)['menuDotHiddenTagActivity'];

        $this->assertSame([
            ['id' => 2, 'name' => 'Backstage', 'slug' => 'backstage', 'color' => '#c0392b', 'icon' => null, 'count' => 1],
        ], $activity);
    }

    public function test_never_sent_to_anyone_else(): void
    {
        $this->assertArrayNotHasKey('menuDotHiddenTagActivity', $this->userAttributes(self::ALICE, self::BOB));
    }

    public function test_absent_until_opted_in(): void
    {
        $this->assertArrayNotHasKey('menuDotHiddenTagActivity', $this->userAttributes(self::BOB, self::BOB));
    }

    public function test_absent_when_the_admin_turned_it_off(): void
    {
        $this->setting('ekumanov-menu-dot.hidden_tags', '0');

        $this->assertArrayNotHasKey('menuDotHiddenTagActivity', $this->userAttributes(self::ALICE, self::ALICE));
    }

    public function test_mark_all_as_read_clears_it(): void
    {
        $this->database()->table('users')->where('id', self::ALICE)->update(['marked_all_as_read_at' => '2026-07-02 00:00:00']);

        $this->assertSame([], $this->userAttributes(self::ALICE, self::ALICE)['menuDotHiddenTagActivity']);
    }

    public function test_marking_the_tag_as_read_clears_it(): void
    {
        $this->database()->table('tag_user')->insert(['user_id' => self::ALICE, 'tag_id' => 2, 'marked_as_read_at' => '2026-07-02 00:00:00']);

        $this->assertSame([], $this->userAttributes(self::ALICE, self::ALICE)['menuDotHiddenTagActivity']);
    }

    public function test_visibility_is_the_forums_not_ours(): void
    {
        $this->database()->table('users')->where('id', self::BOB)->update([
            'preferences' => json_encode(['menuDotHiddenTags' => '2026-06-01T00:00:00+00:00']),
        ]);

        // Bob has read nothing, so his own read state cannot filter anything:
        // 1, 2 and 6 count. The private 7 stays out (core shows is_private
        // discussions to no one without an extension granting it), and so
        // does Secret (restricted, no permission). Whatever the discussion
        // visibility scope says is what counts.
        $names = array_column($this->userAttributes(self::BOB, self::BOB)['menuDotHiddenTagActivity'], 'count', 'name');

        $this->assertSame(['Backstage' => 3], $names);
    }

    public function test_opting_in_through_the_api_stamps_the_server_time(): void
    {
        $response = $this->send($this->request('PATCH', '/api/users/'.self::BOB, [
            'authenticatedAs' => self::BOB,
            'json' => ['data' => ['type' => 'users', 'id' => (string) self::BOB, 'attributes' => ['preferences' => ['menuDotHiddenTags' => true]]]],
        ]));

        $this->assertEquals(200, $response->getStatusCode(), (string) $response->getBody());

        $attributes = json_decode((string) $response->getBody(), true)['data']['attributes'];
        $stamp = Carbon::parse($attributes['preferences']['menuDotHiddenTags']);

        $this->assertLessThan(60, abs($stamp->diffInSeconds(Carbon::now())));
        // Everything in the fixtures predates "now".
        $this->assertSame([], $attributes['menuDotHiddenTagActivity']);
    }

    public function test_settings_reach_the_forum_payload(): void
    {
        $response = $this->send($this->request('GET', '/api', ['authenticatedAs' => self::ALICE]));
        $attributes = json_decode((string) $response->getBody(), true)['data']['attributes'];

        $this->assertSame('unread', $attributes['menuDotNotificationMode']);
        $this->assertTrue($attributes['menuDotFlags']);
        $this->assertTrue($attributes['menuDotHiddenTags']);
    }
}
