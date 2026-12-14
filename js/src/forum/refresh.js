import app from 'flarum/forum/app';
import { flagsDot, hiddenTagsOptedIn } from './menuDot';

const MIN_INTERVAL = 60 * 1000;

let lastRefresh = Date.now();
let inFlight = false;

/**
 * Re-read the counts behind the dot.
 *
 * The counts only come with the page and through realtime, and iOS suspends
 * the websocket of a background tab: anything that happened meanwhile is never
 * replayed. So when the tab comes back into view, ask again: at most once a
 * minute, one request for the user (notifications, hidden tags) and, for
 * moderators, one for the forum (open flags).
 */
export function refresh(force = false) {
  const user = app.session.user;

  if (!user || inFlight) return;
  if (!force && Date.now() - lastRefresh < MIN_INTERVAL) return;

  lastRefresh = Date.now();
  inFlight = true;

  const requests = [app.store.find('users', user.id())];

  if (app.forum.attribute('menuDotFlags') && app.forum.attribute('canViewFlags')) {
    requests.push(
      app
        .request({ method: 'GET', url: app.forum.attribute('apiUrl') })
        .then((payload) => app.store.pushPayload(payload))
    );
  }

  Promise.all(requests.map((p) => p.catch(() => {})))
    .then(() => m.redraw())
    .finally(() => {
      inFlight = false;
    });
}

export function installRefresh() {
  document.addEventListener('visibilitychange', () => {
    if (document.visibilityState === 'visible') refresh();
  });

  // bfcache restore on iOS Safari: the page is shown again without a load.
  window.addEventListener('pageshow', (e) => {
    if (e.persisted) refresh();
  });
}

