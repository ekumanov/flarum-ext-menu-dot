<?php

/*
 * This file is part of ekumanov/flarum-ext-menu-dot.
 *
 * For detailed copyright and license information, please view the
 * LICENSE file that was distributed with this source code.
 */

use Ekumanov\MenuDot\Api\UserResourceFields;
use Ekumanov\MenuDot\HiddenTagActivity;
use Flarum\Api\Resource;
use Flarum\Extend;

return [
    (new Extend\Frontend('forum'))
        ->js(__DIR__.'/js/dist/forum.js')
        ->css(__DIR__.'/resources/less/forum.less'),

    (new Extend\Frontend('admin'))
        ->js(__DIR__.'/js/dist/admin.js'),

    new Extend\Locales(__DIR__.'/resources/locale'),

    (new Extend\Settings())
        // 'unread': the dot stays while any notification is unread, so it
        // survives looking at the list on another device. 'new' is core's
        // behaviour: only notifications since the list was last opened.
        ->default('ekumanov-menu-dot.notification_mode', 'unread')
        ->default('ekumanov-menu-dot.flags', true)
        ->default('ekumanov-menu-dot.hidden_tags', true)
        ->serializeToForum('menuDotNotificationMode', 'ekumanov-menu-dot.notification_mode')
        ->serializeToForum('menuDotFlags', 'ekumanov-menu-dot.flags', 'boolval')
        ->serializeToForum('menuDotHiddenTags', 'ekumanov-menu-dot.hidden_tags', 'boolval'),

    // The member's choice of hidden tags: tag id => the moment that tag was
    // switched on (ISO 8601). Only posts after that moment count, so switching
    // a tag on does not light the dot for its old, never-opened discussions.
    (new Extend\User())
        ->registerPreference('menuDotHiddenTags', [HiddenTagActivity::class, 'normalisePreference'], null),

    (new Extend\ApiResource(Resource\UserResource::class))
        ->fields(UserResourceFields::class),
];
