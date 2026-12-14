import app from 'flarum/forum/app';
import HeaderDropdown from 'flarum/forum/components/HeaderDropdown';
import Link from 'flarum/common/components/Link';
import Icon from 'flarum/common/components/Icon';
import classList from 'flarum/common/utils/classList';
import extractText from 'flarum/common/utils/extractText';

import { hiddenTagActivity } from '../menuDot';

/**
 * "Hidden tags" in the header (desktop) and the menu drawer (phone), shown
 * only while hidden tags have posts the member has not read.
 *
 * Not a notification: it is derived from read state on every request, so it
 * is always right and clears itself as the posts are read.
 *
 * One tag: the entry goes straight to it. Several: it opens a list, one row
 * per tag with its count.
 */
export default class HiddenTagsDropdown extends HeaderDropdown {
  static initAttrs(attrs) {
    attrs.className = classList('MenuDot-HiddenTagsDropdown', attrs.className);
    attrs.label = attrs.label || extractText(app.translator.trans('ekumanov-menu-dot.forum.hidden_tags.label'));
    attrs.icon = attrs.icon || 'fas fa-eye-slash';

    super.initAttrs(attrs);
  }

  tags() {
    return hiddenTagActivity(app.session.user);
  }

  getUnreadCount() {
    return this.tags().reduce((sum, tag) => sum + tag.count, 0);
  }

  // Always "new": it only exists while there is something unread.
  getNewCount() {
    return this.tags().length;
  }

  onclick(e) {
    const tags = this.tags();

    // With one tag there is nothing to choose: go there.
    if (tags.length === 1) {
      e?.preventDefault?.();
      e?.stopPropagation?.();
      app.drawer.hide();
      m.route.set(this.route(tags[0]));
    }
  }

  goToRoute() {
    const tags = this.tags();

    if (tags.length) m.route.set(this.route(tags[0]));
  }

  route(tag) {
    return app.route('tag', { tags: tag.slug });
  }

  getContent() {
    return (
      <ul className="MenuDot-HiddenTagsList">
        <li className="MenuDot-HiddenTagsList-title">{app.translator.trans('ekumanov-menu-dot.forum.hidden_tags.title')}</li>
        {this.tags().map((tag) => (
          <li>
            <Link href={this.route(tag)} className="MenuDot-HiddenTagsList-item" onclick={() => app.drawer.hide()}>
              {tag.icon ? (
                <Icon name={tag.icon} className="MenuDot-HiddenTagsList-icon" style={{ color: tag.color || undefined }} />
              ) : (
                <span className="MenuDot-HiddenTagsList-swatch" style={{ background: tag.color || undefined }} />
              )}
              <span className="MenuDot-HiddenTagsList-name">{tag.name}</span>
              <span className="MenuDot-HiddenTagsList-count">
                {app.translator.trans('ekumanov-menu-dot.forum.hidden_tags.count', { count: tag.count })}
              </span>
            </Link>
          </li>
        ))}
      </ul>
    );
  }
}
