/**
 * Floating inquiry chatbot (Alpine.data('chatbot')).
 *
 * Answers are always rendered with x-text, never as HTML, so nothing the
 * model returns can inject markup. The transcript is kept in sessionStorage
 * only as a convenience while browsing; the server keeps the real log.
 */
const STORAGE_KEY = 'bookease.chat.v1';
const MAX_KEPT = 30;
// The backend may fall back to a lighter model, so answers can take 10–40 s.
const SLOW_AFTER_MS = 8000; // show "still checking…" after this
const GIVE_UP_AFTER_MS = 75000; // abort a stalled request (PHP allows 120 s)
// Live chat (owner/staff took over): check for replies every 5 s while someone
// is answering, every 20 s for half an hour after the guest's last message,
// never while the tab is hidden, so the hosting's daily request limit is safe.
const LIVE_POLL_MS = 5000;
const IDLE_POLL_MS = 20000;
const WATCH_FOR_MS = 30 * 60 * 1000;

const makeStorage = (key) => ({
    read() {
        try {
            const raw = window.sessionStorage.getItem(key);
            const data = raw ? JSON.parse(raw) : null;
            return Array.isArray(data) ? data : [];
        } catch {
            return [];
        }
    },
    write(messages) {
        try {
            window.sessionStorage.setItem(key, JSON.stringify(messages.slice(-MAX_KEPT)));
        } catch {
            /* storage blocked or full: the chat still works for this page */
        }
    },
    clear() {
        try {
            window.sessionStorage.removeItem(key);
        } catch {
            /* ignore */
        }
    },
});

const readMeta = (key) => {
    try {
        return JSON.parse(window.sessionStorage.getItem(key) || '{}') || {};
    } catch {
        return {};
    }
};

const writeMeta = (key, meta) => {
    try {
        window.sessionStorage.setItem(key, JSON.stringify(meta));
    } catch {
        /* storage blocked: live updates still work on this page */
    }
};

const csrfToken = () => document.querySelector('meta[name="csrf-token"]')?.content ?? '';

/**
 * storageKey: separate transcripts for the guest widget and the owner's test panel.
 * resetEndpoint: optional POST on "Start over", so the server forgets the chat's history too.
 * updatesEndpoint: the guest widget's check for staff replies (live chat); off for the owner's test chat.
 */
export default ({ endpoint, maxLength = 500, storageKey = STORAGE_KEY, resetEndpoint = null, updatesEndpoint = null }) => {
    const storage = makeStorage(storageKey);
    const metaKey = `${storageKey}.live`;

    return {
        open: false,
        draft: '',
        sending: false,
        slow: false,
        messages: [],
        maxLength,
        nextId: 1,
        liveWith: null, // 'the owner' or 'resort staff' while a person is answering
        popup: '',
        unseen: 0,
        lastReplyId: 0,
        lastActiveAt: 0,
        pollTimer: null,

        init() {
            this.messages = storage.read();
            this.nextId = this.messages.reduce((max, m) => Math.max(max, m.id || 0), 0) + 1;

            if (updatesEndpoint) {
                const meta = readMeta(metaKey);
                this.liveWith = meta.liveWith || null;
                this.lastReplyId = meta.lastReplyId || 0;
                this.lastActiveAt = meta.lastActiveAt || 0;
                document.addEventListener('visibilitychange', () => this.schedule(document.hidden ? null : 300));
                // Carry on across pages: check soon if the guest was chatting recently.
                this.schedule(1500);
            }

            // An always-open chat (the owner's test panel) starts at the latest message, not the oldest.
            this.$nextTick(() => {
                const log = this.$refs.log;
                if (log) log.scrollTop = log.scrollHeight;
            });
        },

        get remaining() {
            return this.maxLength - this.draft.length;
        },

        toggle() {
            this.open ? this.close() : this.show();
        },

        show() {
            this.open = true;
            this.unseen = 0;
            this.popup = '';
            this.$nextTick(() => {
                this.scrollToEnd();
                this.$refs.input?.focus();
            });
        },

        close() {
            this.open = false;
            this.$nextTick(() => this.$refs.launcher?.focus());
        },

        reset() {
            this.messages = [];
            storage.clear();
            if (resetEndpoint) {
                fetch(resetEndpoint, {
                    method: 'POST',
                    headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrfToken(), 'X-Requested-With': 'XMLHttpRequest' },
                    credentials: 'same-origin',
                }).catch(() => { /* the old history expires on its own after 30 minutes */ });
            }
            this.$refs.input?.focus();
        },

        saveMeta() {
            writeMeta(metaKey, { liveWith: this.liveWith, lastReplyId: this.lastReplyId, lastActiveAt: this.lastActiveAt });
        },

        /** A person took over (or handed back): say so in the chat and, if it's closed, pop up. */
        setLive(live) {
            const withWhom = live?.with || null;
            if (withWhom && withWhom !== this.liveWith) {
                this.push('notice', `You’re now chatting with ${withWhom}.`);
                this.notify(`You’re now chatting with ${withWhom}.`);
            } else if (!withWhom && this.liveWith) {
                this.push('notice', 'The resort assistant is answering again.');
            }
            this.liveWith = withWhom;
            this.saveMeta();
        },

        notify(text) {
            if (this.open) return;
            this.unseen += 1;
            this.popup = text;
        },

        schedule(delay = undefined) {
            clearTimeout(this.pollTimer);
            if (!updatesEndpoint || document.hidden || delay === null) return;
            const watching = this.liveWith || Date.now() - this.lastActiveAt < WATCH_FOR_MS;
            if (!watching) return;
            this.pollTimer = setTimeout(() => this.poll(), delay ?? (this.liveWith ? LIVE_POLL_MS : IDLE_POLL_MS));
        },

        async poll() {
            try {
                const response = await fetch(`${updatesEndpoint}?after=${this.lastReplyId}`, {
                    headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                    credentials: 'same-origin',
                });
                if (response.ok) {
                    const data = await response.json();
                    // The notice first, then the reply that came with it.
                    this.setLive(data.live);
                    (data.replies || []).forEach((reply) => {
                        if (reply.id <= this.lastReplyId) return;
                        this.lastReplyId = reply.id;
                        this.push('staff', reply.text, { from: reply.from });
                        this.notify(`${reply.from}: ${reply.text}`);
                    });
                    this.saveMeta();
                }
            } catch {
                /* offline for a moment: try again on the next tick */
            }
            this.schedule();
        },

        push(role, text, extra = {}) {
            this.messages.push({ id: this.nextId++, role, text, ...extra });
            storage.write(this.messages);
            this.$nextTick(() => this.scrollToEnd());
        },

        scrollToEnd() {
            const log = this.$refs.log;
            if (log) log.scrollTo({ top: log.scrollHeight, behavior: 'smooth' });
        },

        ask(text) {
            this.draft = text;
            this.send();
        },

        async send() {
            const question = this.draft.trim();
            if (!question || this.sending) return;

            if (question.length > this.maxLength) {
                this.push('error', `Please keep your question under ${this.maxLength} characters.`);
                return;
            }

            this.draft = '';
            this.push('user', question);
            this.sending = true;
            if (updatesEndpoint) {
                this.lastActiveAt = Date.now();
                this.saveMeta();
            }
            this.slow = false;

            const slowTimer = setTimeout(() => {
                this.slow = true;
                this.$nextTick(() => this.scrollToEnd());
            }, SLOW_AFTER_MS);
            const controller = new AbortController();
            const giveUpTimer = setTimeout(() => controller.abort(), GIVE_UP_AFTER_MS);

            try {
                const token = csrfToken();
                const response = await fetch(endpoint, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        Accept: 'application/json',
                        'X-CSRF-TOKEN': token,
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                    credentials: 'same-origin',
                    body: JSON.stringify({ question }),
                    signal: controller.signal,
                });

                const data = await response.json().catch(() => ({}));

                if (response.ok && typeof data.answer === 'string') {
                    this.setLive(null);
                    this.push('bot', data.answer, { fallback: Boolean(data.fallback) });
                } else if (response.ok && data.live) {
                    // A person has the chat: the message went to them; their reply comes by polling.
                    this.setLive(data.live);
                } else if (response.status === 429) {
                    this.push('error', data.message || 'You’re sending questions quickly. Please wait a moment.');
                } else if (response.status === 419) {
                    this.push('error', 'Your session expired. Please refresh the page and ask again.');
                } else if (response.status === 422) {
                    this.push('error', data.errors?.question?.[0] || 'Please check your question and try again.');
                } else {
                    this.push('error', 'Something went wrong. Please try again, or contact the resort directly.');
                }
            } catch (error) {
                this.push('error', error?.name === 'AbortError'
                    ? 'The assistant is taking too long to answer. Please try again in a moment, or contact the resort directly.'
                    : 'You seem to be offline. Please check your connection and try again.');
            } finally {
                clearTimeout(slowTimer);
                clearTimeout(giveUpTimer);
                this.sending = false;
                this.slow = false;
                this.schedule();
                this.$nextTick(() => this.$refs.input?.focus());
            }
        },
    };
};
