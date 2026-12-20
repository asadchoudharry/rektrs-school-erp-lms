import assert from "node:assert/strict";
import test from "node:test";
import { watchPortalSessionExpiry } from "../app/portal-session-expiry.mjs";

function fakeClock() {
  let now = 0;
  let next = 0;
  const jobs = new Map();
  return {
    now: () => now,
    schedule(callback, delay) {
      const id = ++next;
      jobs.set(id, { at: now + delay, callback });
      return id;
    },
    cancel(id) { jobs.delete(id); },
    pending: () => jobs.size,
    advance(to) {
      for (;;) {
        const job = [...jobs.entries()].sort((a, b) => a[1].at - b[1].at)[0];
        if (!job || job[1].at > to) break;
        jobs.delete(job[0]);
        now = job[1].at;
        job[1].callback();
      }
      now = to;
    },
  };
}

test("session expiry is asynchronous, exact and one-shot", () => {
  const clock = fakeClock();
  let expired = 0;
  const cancel = watchPortalSessionExpiry(1250, () => expired++, clock);
  assert.equal(expired, 0);
  clock.advance(1249);
  assert.equal(expired, 0);
  clock.advance(1250);
  assert.equal(expired, 1);
  clock.advance(5000);
  assert.equal(expired, 1);
  assert.equal(clock.pending(), 0);
  cancel();
});

test("invalid and already expired sessions fail closed on the initial tick", () => {
  for (const deadline of [NaN, Infinity, 0, -1]) {
    const clock = fakeClock();
    let expired = false;
    watchPortalSessionExpiry(deadline, () => { expired = true; }, clock);
    assert.equal(expired, false);
    clock.advance(0);
    assert.equal(expired, true);
    assert.equal(clock.pending(), 0);
  }
});

test("unmount and revision changes cancel stale expiry work", () => {
  const clock = fakeClock();
  let expired = 0;
  const cancel = watchPortalSessionExpiry(100, () => expired++, clock);
  clock.advance(0);
  cancel();
  clock.advance(1000);
  assert.equal(expired, 0);
  assert.equal(clock.pending(), 0);
  const cleanupBeforeFirstTick = watchPortalSessionExpiry(1000, () => expired++, clock);
  cleanupBeforeFirstTick();
  clock.advance(1001);
  assert.equal(expired, 0);
});
