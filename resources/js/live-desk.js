/**
 * Live chat desk (Alpine.data('liveDesk')): the owner or staff answering a
 * guest's chat in person. New guest messages arrive by polling the feed
 * (every 5 s while someone holds the chat, 10 s otherwise, paused while the
 * tab is hidden). Everything is rendered with x-text, never as HTML.
 */
const csrfToken = () => document.querySelector('meta[name="csrf-token"]')?.content ?? '';

const post = (url, body = {}) =>
    fetch(url, {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            Accept: 'application/json',
            'X-CSRF-TOKEN': csrfToken(),
            'X-Requested-With': 'XMLHttpRequest',
        },
        credentials: 'same-origin',
        body: JSON.stringify(body),
    });

export default ({ items = [], live = null, feedUrl, takeOverUrl, replyUrl, releaseUrl }) => ({
    items,
    live,
    draft: '',
    sending: false,
    busy: false,
    error: '',
    timer: null,

    init() {
        this.$nextTick(() => this.scrollToEnd(false));
        this.schedule();
        document.addEventListener('visibilitychange', () => this.schedule());
    },

    destroy() {
        clearTimeout(this.timer);
    },

    get afterMessage() {
        return this.items.filter((i) => i.kind !== 'staff').reduce((max, i) => Math.max(max, i.id), 0);
    },

    get afterReply() {
        return this.items.filter((i) => i.kind === 'staff').reduce((max, i) => Math.max(max, i.id), 0);
    },

    schedule() {
        clearTimeout(this.timer);
        if (document.hidden) return;
        this.timer = setTimeout(() => this.poll(), this.live ? 5000 : 10000);
    },

    async poll() {
        try {
            const response = await fetch(`${feedUrl}?after_message=${this.afterMessage}&after_reply=${this.afterReply}`, {
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                credentials: 'same-origin',
            });
            if (response.ok) {
                const data = await response.json();
                this.merge(data.items || []);
                this.live = data.live;
            }
        } catch {
            /* offline for a moment: try again on the next tick */
        }
        this.schedule();
    },

    merge(newItems) {
        const known = new Set(this.items.map((i) => i.key));
        const fresh = newItems.filter((i) => !known.has(i.key));
        if (!fresh.length) return;
        this.items.push(...fresh);
        this.$nextTick(() => this.scrollToEnd());
    },

    scrollToEnd(smooth = true) {
        const log = this.$refs.log;
        if (log) log.scrollTo({ top: log.scrollHeight, behavior: smooth ? 'smooth' : 'auto' });
    },

    async takeOver() {
        await this.act(takeOverUrl);
        this.$nextTick(() => this.$refs.input?.focus());
    },

    async release() {
        await this.act(releaseUrl);
    },

    async act(url) {
        if (this.busy) return;
        this.busy = true;
        this.error = '';
        try {
            const response = await post(url);
            const data = await response.json().catch(() => ({}));
            if (response.ok) {
                this.live = data.live;
            } else {
                this.error = 'That didn’t go through. Please try again.';
            }
        } catch {
            this.error = 'You seem to be offline. Please try again.';
        } finally {
            this.busy = false;
            this.schedule();
        }
    },

    async send() {
        const body = this.draft.trim();
        if (!body || this.sending) return;

        this.sending = true;
        this.error = '';
        try {
            const response = await post(replyUrl, { body });
            const data = await response.json().catch(() => ({}));
            if (response.ok) {
                this.draft = '';
                this.merge([data.item]);
                this.live = data.live;
            } else if (response.status === 422) {
                this.error = data.errors?.body?.[0] || 'Please check your reply.';
            } else {
                this.error = 'Your reply wasn’t sent. Please try again.';
            }
        } catch {
            this.error = 'You seem to be offline. Your reply wasn’t sent.';
        } finally {
            this.sending = false;
            this.schedule();
            this.$nextTick(() => this.$refs.input?.focus());
        }
    },

    time(iso) {
        return new Date(iso).toLocaleTimeString([], { hour: 'numeric', minute: '2-digit' });
    },
});
