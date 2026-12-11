/**
 * Real-Time Live Sync Engine (Zero-Refresh Updates)
 * Polls api/realtime.php every 3 seconds when tab is visible and triggers targeted UI reloads
 * ONLY when database state hashes change.
 */
class RealtimeSync {
    constructor(callbacks = {}, intervalMs = 3000) {
        this.callbacks = callbacks;
        this.intervalMs = intervalMs;
        this.hashes = null;
        this.timer = null;
        this.inFlight = false;
    }

    start() {
        this.tick();
        this.timer = setInterval(() => {
            if (!document.hidden) this.tick();
        }, this.intervalMs);
        document.addEventListener('visibilitychange', () => {
            if (!document.hidden) this.tick();
        });
    }

    tick() {
        if (this.inFlight) return;
        this.inFlight = true;
        $.getJSON('api/realtime.php')
            .done((res) => {
                if (!res || !res.success || !res.hashes) return;
                const h = res.hashes;
                if (this.hashes === null) {
                    this.hashes = h;
                    if (this.callbacks.onInit) this.callbacks.onInit(res);
                    return;
                }
                const prev = this.hashes;
                this.hashes = h;

                if (h.courts !== prev.courts && this.callbacks.onCourts) this.callbacks.onCourts(res);
                if (h.bookings !== prev.bookings && this.callbacks.onBookings) this.callbacks.onBookings(res);
                if (h.sessions !== prev.sessions && this.callbacks.onSessions) this.callbacks.onSessions(res);
                if (h.users !== prev.users && this.callbacks.onUsers) this.callbacks.onUsers(res);
                if (h.logs !== prev.logs && this.callbacks.onLogs) this.callbacks.onLogs(res);
                if (h.notifs !== prev.notifs && this.callbacks.onNotifs) this.callbacks.onNotifs(res);
            })
            .always(() => { this.inFlight = false; });
    }
}
window.RealtimeSync = RealtimeSync;
