# Menu Dot

A Flarum 2.0 extension that makes the dot on the mobile menu button (☰) something you can trust.

Out of the box, Flarum lights that dot only for notifications that arrived **since you last opened the notification list, on any device**. Glance at the list on your computer and the dot disappears from your phone, even though the notification is still unread. Flagged posts never light it at all.

## What it does

- **Notifications:** the dot stays on while any notification is **unread**. Admins can switch back to Flarum's behaviour.
- **Flags:** for moderators, the dot stays on while flagged posts are waiting.
- **Private messages (Flarum 2.1+ with Messages):** the dot stays on while a conversation has unread messages. Messages shows the count on its envelope in the header, which on a phone is inside the menu, and its bell notification is off by default.
- **Hidden tags (opt-in, per tag):** under *Settings → Notifications*, each member gets one switch per hidden tag they can see, and the dot lights when a tag they switched on gets posts they haven't read. "Hidden" covers tags the admin hid and, with FoF Follow Tags, tags the member hid. While there is something to read, a **Hidden tags** entry appears in the menu (in the header on desktop) with a count:
  - one tag: tapping it opens that tag;
  - several: tapping it lists them, one row per tag with its number of discussions.

  Hidden tags with unread posts also get a small dot in the sidebar. Each tag only counts posts from the moment it was switched on, so turning one on doesn't flag years of unopened discussions. Reading the posts, *Mark all as read*, marking the tag read, or ignoring a discussion clears it. Nothing is stored: it is worked out from read state, using the forum's own discussion visibility, so a member is never told about a discussion they can't see.
- **Grouped notifications:** Flarum shows several notifications of one kind about one post (three likes, say) as a single entry, but reading it only takes 1 off the unread count; the real count is fetched again so the dot doesn't stay lit.
- **Menu sheet fix:** tapping Notifications or Flags in the menu opens their page, as Flarum intends, but Flarum (2.0 and 2.1) also opens their dropdown and leaves it open, so the next time the menu opens a half-screen list without controls covers it. The tap now only opens the page.
- **Catch-up on return:** when the tab comes back into view (iOS suspends background tabs and their realtime connection), the counts are fetched again, at most once a minute.

## Install

```sh
composer require ekumanov/flarum-ext-menu-dot
php flarum extension:enable ekumanov-menu-dot
```

No migrations.

## Tests

```sh
DB_DRIVER=mysql DB_HOST=127.0.0.1 DB_PORT=3306 DB_DATABASE=flarum_test DB_USERNAME=root DB_PASSWORD=root composer test:setup
composer test
```

## License

MIT
