import app from 'flarum/forum/app';

/**
 * The things that can light the dot on the mobile menu button. Kept in one
 * place so the button, the tag markers and the refresh logic agree.
 */

export function notificationDot(user) {
  if (app.forum.attribute('menuDotNotificationMode') === 'new') {
    return !!user.newNotificationCount();
  }

  // Unread, not "new since the list was last opened": glancing at the list on
  // another device must not make the dot disappear here. newNotificationCount
  // is ORed in because realtime bumps both, and a stale unread count of 0 from
  // before the socket woke up should not hide a fresh arrival.
  return !!(user.unreadNotificationCount() || user.newNotificationCount());
}

/**
 * Unread private conversations (core flarum/messages, Flarum 2.1+). Messages
 * counts them on the envelope in the header, which on a phone sits inside the
 * menu, and its bell notification is off by default, so without this a new
 * message shows nothing until the menu is opened. The attribute only exists
 * when Messages is enabled.
 */
export function messagesDot(user) {
  return (Number(user.attribute('unreadDialogCount')) || 0) > 0;
}

export function flagsDot() {
  // flagCount is only in the payload for people who can see flags.
  return !!app.forum.attribute('menuDotFlags') && (app.forum.attribute('flagCount') || 0) > 0;
}

/**
 * The member's chosen hidden tags: { [tagId]: ISO time it was switched on }.
 */
export function chosenHiddenTags(user) {
  const value = user?.preferences()?.menuDotHiddenTags;

  return value && typeof value === 'object' && !Array.isArray(value) ? value : {};
}

export function hiddenTagsOptedIn(user) {
  return !!app.forum.attribute('menuDotHiddenTags') && Object.keys(chosenHiddenTags(user)).length > 0;
}

/**
 * Hidden tags with unread posts: [{id, name, slug, color, icon, count}].
 */
export function hiddenTagActivity(user) {
  if (!user || !hiddenTagsOptedIn(user)) return [];

  return user.attribute('menuDotHiddenTagActivity') || [];
}

export function hiddenTagIds(user) {
  return hiddenTagActivity(user).map((tag) => String(tag.id));
}

export function menuHasDot() {
  const user = app.session.user;

  if (!user) return false;

  return notificationDot(user) || messagesDot(user) || flagsDot() || hiddenTagIds(user).length > 0;
}
