// Keep clock reads and expiry transitions outside React rendering. The clock
// is injectable so expiry, cancellation and timer boundaries can be tested.
const browserClock = {
  now: () => Date.now(),
  schedule: (callback, delay) => globalThis.setTimeout(callback, delay),
  cancel: (timer) => globalThis.clearTimeout(timer),
};

/**
 * @param {number} deadline Absolute session expiry time in milliseconds.
 * @param {() => void} onExpired
 * @param {{now: () => number, schedule: (callback: () => void, delay: number) => ReturnType<typeof setTimeout>, cancel: (timer: ReturnType<typeof setTimeout>) => void}} clock
 * @returns {() => void}
 */
export function watchPortalSessionExpiry(deadline, onExpired, clock = browserClock) {
  let stopped = false;
  let timer = clock.schedule(check, 0);

  function check() {
    if (stopped) return;
    const remaining = deadline - clock.now();
    if (!Number.isFinite(remaining) || remaining <= 0) {
      stopped = true;
      onExpired();
      return;
    }
    // Resample the wall clock periodically to account for clock changes.
    timer = clock.schedule(check, Math.min(1000, remaining));
  }

  return () => {
    stopped = true;
    clock.cancel(timer);
  };
}
