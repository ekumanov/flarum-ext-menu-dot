import app from 'flarum/forum/app';
import { extend, override } from 'flarum/common/extend';
import Navigation from 'flarum/common/components/Navigation';
import IndexSidebar from 'flarum/forum/components/IndexSidebar';
import HeaderSecondary from 'flarum/forum/components/HeaderSecondary';
import NotificationModel from 'flarum/common/models/Notification';
import HeaderDropdown from 'flarum/forum/components/HeaderDropdown';
import DiscussionPage from 'flarum/forum/components/DiscussionPage';
import Switch from 'flarum/common/components/Switch';
import classList from 'flarum/common/utils/classList';

import { chosenHiddenTags, hiddenTagIds, menuHasDot } from './menuDot';
import { installRefresh, refresh } from './refresh';
import HiddenTagsDropdown from './components/HiddenTagsDropdown';

app.initializers.add(
  'ekumanov-menu-dot',
  () => {
    // The dot on the mobile menu button. Core sets `new` from
    // newNotificationCount alone; replace that with our own decision.
    extend(Navigation.prototype, 'getDrawerButton', function (button) {
      if (!button || !button.attrs) return;

      const base = String(button.attrs.className || '')
        .split(/\s+/)
        .filter((c) => c && c !== 'new')
        .join(' ');

      button.attrs.className = classList(base, { new: menuHasDot() });
    });

    installRefresh();

    // In the drawer, Notifications (and Flags) open their page, but the same
    // tap also reaches Bootstrap's dropdown toggle, which opens the dropdown
    // and leaves it open. The next time the drawer opens, that leftover
    // dropdown covers it as a 70%-high sheet with no page controls. Core bug
    // in 2.0, fixed in 2.1.0 (flarum/framework#5754, #5773), whose
    // HeaderDropdown has `inDrawer()` and handles it better than this (a
    // second tap while the drawer slides away, keyboard presses). So patch
    // only a core without it; on 2.1 core's own handler runs untouched.
    //
    // Bootstrap listens on the document, and also on the button itself once
    // a CloseWatcher has toggled it, so stop the tap for every other handler,
    // not just its bubbling. Tapping the page that is already open changes no
    // route, so close the drawer here too.
    if (typeof HeaderDropdown.prototype.inDrawer !== 'function') {
      override(HeaderDropdown.prototype, 'onclick', function (original, e, ...args) {
        if (app.drawer.isOpen()) {
          e?.preventDefault?.();
          e?.stopImmediatePropagation?.();
          app.drawer.hide();
          this.goToRoute();
          return;
        }

        return original(e, ...args);
      });
    }

    // Core groups notifications by (type, subject) in the list, and reading
    // one entry marks every row of its group read on the server, but the
    // client only takes 1 off the unread count. Three likes on one post =
    // count 3, read the entry, count 2: the dot would stay lit. Re-read the
    // real count once the save has landed. Hooked on the model's save, not
    // the component's markAsRead, which drops the save's promise: a fixed
    // delay could ask before the server had the read.
    override(NotificationModel.prototype, 'save', function (original, data, ...args) {
      const result = original(data, ...args);

      if (data && data.isRead === true && result && typeof result.then === 'function') {
        result.then(
          () => refresh(true),
          () => {}
        );
      }

      return result;
    });

    // The entry that says what the dot is about. Next to notifications (20)
    // and flags (15); only there while something is unread.
    extend(HeaderSecondary.prototype, 'items', function (items) {
      if (hiddenTagIds(app.session.user).length) {
        items.add('menuDotHiddenTags', <HiddenTagsDropdown />, 14);
      }
    });

    // Tag markers in the drawer / index sidebar, so a member can see which
    // hidden tag the dot is about.
    const tagLinkModule = flarum.reg.get('flarum-tags', 'forum/components/TagLinkButton');
    const TagLinkButton = tagLinkModule?.default ?? tagLinkModule;

    if (TagLinkButton) {
      extend(TagLinkButton.prototype, 'linkItems', function (items, tag) {
        if (tag && hiddenTagIds(app.session.user).includes(String(tag.id()))) {
          items.add('menuDot', <span className="MenuDot-tagDot" aria-hidden="true" />, 80);
        }
      });

      // A hidden tag is often not in the sidebar at all (no position, not in
      // the top three of "more"). Then put the marker on the Tags link.
      extend(IndexSidebar.prototype, 'navItems', function (items) {
        const ids = hiddenTagIds(app.session.user);

        if (!ids.length || !items.has('tags')) return;
        if (ids.every((id) => items.has('tag' + id))) return;

        const tags = items.get('tags');

        if (tags && tags.attrs) {
          tags.attrs.className = classList(tags.attrs.className, 'MenuDot-hasDot');
        }
      });
    }

    // Reading a discussion in a hidden tag can clear the dot: ask again on
    // the way out, rather than waiting for the next page load.
    extend(DiscussionPage.prototype, 'onremove', function () {
      const ids = hiddenTagIds(app.session.user);
      const tags = this.discussion?.tags?.() || [];

      if (ids.length && tags.some((tag) => tag && ids.includes(String(tag.id())))) {
        // Core saves the read position on a short debounce; let it land first.
        setTimeout(() => refresh(true), 1500);
      }
    });

    // The member's choice, under Settings → Notifications: one switch per
    // hidden tag they can see.
    flarum.reg.onLoad('core', 'forum/components/SettingsPage', (module) => {
      const SettingsPage = module?.default ?? module;

      extend(SettingsPage.prototype, 'oninit', function () {
        if (!app.forum.attribute('menuDotHiddenTags') || !TagLinkButton) return;

        this.menuDotSaving = {};
        this.menuDotTags = null;

        // Hidden tags are often not in the store yet (no sidebar position),
        // so ask for the full list the member can see.
        app.store
          .find('tags')
          .then((tags) => {
            this.menuDotTags = tags
              .filter((tag) => tag.isHidden() || tag.attribute('subscription') === 'hide')
              .sort((a, b) => a.name().localeCompare(b.name()));
          })
          .catch(() => {
            this.menuDotTags = [];
          })
          .finally(() => m.redraw());
      });

      extend(SettingsPage.prototype, 'notificationsItems', function (items) {
        if (!this.menuDotTags || !this.menuDotTags.length) return;

        const chosen = chosenHiddenTags(this.user);

        items.add(
          'menuDotHiddenTags',
          <fieldset className="MenuDot-Settings">
            <legend>{app.translator.trans('ekumanov-menu-dot.forum.settings.hidden_tags_heading')}</legend>
            <p className="helpText">{app.translator.trans('ekumanov-menu-dot.forum.settings.hidden_tags_help')}</p>
            <ul>
              {this.menuDotTags.map((tag) => {
                const id = String(tag.id());

                return (
                  <li>
                    <Switch
                      state={id in chosen}
                      loading={this.menuDotSaving[id]}
                      onchange={(value) => {
                        this.menuDotSaving[id] = true;

                        // Copy: savePreferences merges into the stored object.
                        const next = { ...chosenHiddenTags(this.user) };

                        // `true` asks the server to stamp "now" for this tag.
                        if (value) next[id] = true;
                        else delete next[id];

                        this.user.savePreferences({ menuDotHiddenTags: Object.keys(next).length ? next : null }).finally(() => {
                          this.menuDotSaving[id] = false;
                          m.redraw();
                        });
                      }}
                    >
                      <span className="MenuDot-Settings-swatch" style={{ background: tag.color() || undefined }} />
                      {tag.name()}
                    </Switch>
                  </li>
                );
              })}
            </ul>
          </fieldset>,
          80
        );
      });
    });
  },
  // After flarum-tags, so its navItems have been added by the time ours run.
  -10
);
