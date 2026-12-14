import app from 'flarum/admin/app';
import Extend from 'flarum/common/extenders';

export default [
  new Extend.Admin()
    .setting(
      () => ({
        setting: 'ekumanov-menu-dot.notification_mode',
        label: app.translator.trans('ekumanov-menu-dot.admin.settings.notification_mode_label'),
        help: app.translator.trans('ekumanov-menu-dot.admin.settings.notification_mode_help'),
        type: 'select',
        options: {
          unread: app.translator.trans('ekumanov-menu-dot.admin.settings.notification_mode_unread'),
          new: app.translator.trans('ekumanov-menu-dot.admin.settings.notification_mode_new'),
        },
        default: 'unread',
      }),
      30
    )
    .setting(
      () => ({
        setting: 'ekumanov-menu-dot.flags',
        label: app.translator.trans('ekumanov-menu-dot.admin.settings.flags_label'),
        help: app.translator.trans('ekumanov-menu-dot.admin.settings.flags_help'),
        type: 'boolean',
      }),
      20
    )
    .setting(
      () => ({
        setting: 'ekumanov-menu-dot.hidden_tags',
        label: app.translator.trans('ekumanov-menu-dot.admin.settings.hidden_tags_label'),
        help: app.translator.trans('ekumanov-menu-dot.admin.settings.hidden_tags_help'),
        type: 'boolean',
      }),
      10
    ),
];
