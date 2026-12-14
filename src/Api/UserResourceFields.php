<?php

/*
 * This file is part of ekumanov/flarum-ext-menu-dot.
 *
 * For detailed copyright and license information, please view the
 * LICENSE file that was distributed with this source code.
 */

namespace Ekumanov\MenuDot\Api;

use Ekumanov\MenuDot\HiddenTagActivity;
use Flarum\Api\Context;
use Flarum\Api\Resource\ForumResource;
use Flarum\Api\Resource\UserResource;
use Flarum\Api\Schema;
use Flarum\User\User;

class UserResourceFields
{
    public function __construct(
        protected HiddenTagActivity $activity
    ) {
    }

    public function __invoke(): array
    {
        return [
            // Only ever sent to the member themselves, only once they opted in,
            // and only where core sends their preferences (the forum payload
            // and the users endpoint): not every time they are included as the
            // author of a post, since it costs a query.
            Schema\Arr::make('menuDotHiddenTagActivity')
                ->visible(fn (User $user, Context $context) => ($context->collection instanceof UserResource || $context->collection instanceof ForumResource)
                    && $context->getActor()->id === $user->id
                    && $this->activity->enabledFor($user))
                ->get(fn (User $user) => $this->activity->forUser($user)),
        ];
    }
}
