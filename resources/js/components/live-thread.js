import { listen } from '../live';

/**
 * A parent's conversation with the school: redrawn the moment either side writes (over
 * Reverb), or every 20 seconds without it. Keeps the newest message in view.
 */
export default (config) => ({
    live: false,
    timer: null,

    init() {
        this.$nextTick(() => this.scrollToEnd());
        this.stop = listen(config.user, 'inbox.activity', (data) => {
            if (data.school === config.school && data.thread === config.thread) {
                this.refresh();
            }
        }, (connected) => {
            this.live = connected;
        });
        this.schedule();
    },

    destroy() {
        clearTimeout(this.timer);
        this.stop?.();
    },

    schedule() {
        clearTimeout(this.timer);
        this.timer = setTimeout(() => this.refresh(), this.live ? 60000 : 20000);
    },

    async refresh() {
        try {
            const response = await fetch(config.feed, { headers: { Accept: 'text/html' } });

            if (response.ok) {
                const atEnd = this.$el.scrollHeight - this.$el.scrollTop - this.$el.clientHeight < 120;
                this.$el.innerHTML = await response.text();

                if (atEnd) {
                    this.scrollToEnd();
                }
            }
        } catch {
            // Offline for a moment: try again next time.
        } finally {
            this.schedule();
        }
    },

    scrollToEnd() {
        this.$el.scrollTop = this.$el.scrollHeight;
    },
});
