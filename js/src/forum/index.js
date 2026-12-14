import app from 'flarum/forum/app';
import { extend } from 'flarum/common/extend';
import Navigation from 'flarum/common/components/Navigation';
import IndexSidebar from 'flarum/forum/components/IndexSidebar';
import HeaderSecondary from 'flarum/forum/components/HeaderSecondary';
import DiscussionPage from 'flarum/forum/components/DiscussionPage';
import Switch from 'flarum/common/components/Switch';
import classList from 'flarum/common/utils/classList';
import Stream from 'flarum/common/utils/Stream';

import { hiddenTagIds, hiddenTagsOptedIn, menuHasDot } from './menuDot';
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

    // The member's opt-in, under Settings → Notifications.
    flarum.reg.onLoad('core', 'forum/components/SettingsPage', (module) => {
      const SettingsPage = module?.default ?? module;

      extend(SettingsPage.prototype, 'notificationsItems', function (items) {
        if (!app.forum.attribute('menuDotHiddenTags') || !TagLinkButton) return;

        this.menuDotLoading ??= Stream(false);

        items.add(
          'menuDotHiddenTags',
          <Switch
            state={hiddenTagsOptedIn(this.user)}
            loading={this.menuDotLoading()}
            onchange={(value) => {
              this.menuDotLoading(true);

              // `true` asks the server to stamp "now": only posts after this
              // moment count, so years of unopened discussions stay quiet.
              this.user.savePreferences({ menuDotHiddenTags: value ? true : null }).finally(() => {
                this.menuDotLoading(false);
                m.redraw();
              });
            }}
          >
            {app.translator.trans('ekumanov-menu-dot.forum.settings.hidden_tags_label')}
            <div className="helpText">{app.translator.trans('ekumanov-menu-dot.forum.settings.hidden_tags_help')}</div>
          </Switch>,
          80
        );
      });
    });
  },
  // After flarum-tags, so its navItems have been added by the time ours run.
  -10
);
