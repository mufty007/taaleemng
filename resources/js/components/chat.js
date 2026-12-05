import { firstError } from '../http';
import { listen } from '../live';

const csrf = () => document.querySelector('meta[name="csrf-token"]').content;

/** JSON or multipart request to the app with the CSRF token. */
const request = async (url, method = 'GET', body = null) => {
    const headers = { Accept: 'application/json', 'X-CSRF-TOKEN': csrf() };

    if (body && ! (body instanceof FormData)) {
        headers['Content-Type'] = 'application/json';
        body = JSON.stringify(body);
    }

    return fetch(url, { method, headers, body });
};

const fill = (template, ulid) => template.replace('__MESSAGE__', ulid);

/**
 * The staff chat page: the conversation's messages, the composer with @mentions and files,
 * reactions, edits and a thread panel. With Reverb, a ping arrives the moment anything
 * changes and the page fetches it at once (checking every 30 seconds as a safety net);
 * without it, the page checks every few seconds.
 */
export default (config) => ({
    messages: config.messages,
    hasOlder: config.hasOlder,
    rail: config.rail,
    people: config.people,
    emojis: config.emojis,
    canPost: config.canPost,
    since: new Date().toISOString(),
    draft: '',
    files: [],
    sending: false,
    loadingOlder: false,
    error: null,
    editing: null,
    editText: '',
    picker: null,
    mention: { open: false, query: '', start: 0, index: 0, target: 'draft' },
    thread: { open: false, parent: null, replies: [], draft: '', files: [], sending: false, error: null },
    search: { q: '', results: [], open: false, timer: null },
    timer: null,
    railOpen: false,
    live: false,

    init() {
        this.$nextTick(() => {
            const target = window.location.hash.startsWith('#m-') ? document.getElementById(window.location.hash.slice(1)) : null;
            target ? target.scrollIntoView({ block: 'center' }) : this.scrollToEnd();
        });

        this.onVisibility = () => this.schedule(document.hidden ? 15000 : 1000);
        document.addEventListener('visibilitychange', this.onVisibility);
        this.schedule(4000);

        // Any change in a conversation this person can see: fetch now (the rail's unread counts too).
        this.stopLive = listen(config.userId, 'chat.activity', (data) => {
            if (data.school === config.schoolId) {
                clearTimeout(this.pingTimer);
                this.pingTimer = setTimeout(() => this.poll(), 150);
            }
        }, (connected) => {
            this.live = connected;
        });
    },

    destroy() {
        clearTimeout(this.timer);
        clearTimeout(this.pingTimer);
        this.stopLive?.();
        document.removeEventListener('visibilitychange', this.onVisibility);
    },

    schedule(delay) {
        clearTimeout(this.timer);
        this.timer = setTimeout(() => this.poll(), delay);
    },

    get lastId() {
        return this.messages.reduce((max, message) => Math.max(max, message.id), 0);
    },

    get unreadElsewhere() {
        return [...this.rail.channels, ...this.rail.directs].filter((item) => ! item.active).reduce((sum, item) => sum + item.unread, 0);
    },

    async poll() {
        try {
            const params = new URLSearchParams({ after: this.lastId, since: this.since });
            const response = await request(`${config.urls.messages}?${params}`);

            if (response.ok) {
                const body = await response.json();
                const atEnd = this.nearEnd();
                this.merge(body.messages);
                this.rail = body.rail;
                this.since = body.now;

                if (atEnd && body.messages.length) {
                    this.$nextTick(() => this.scrollToEnd());
                }

                if (this.thread.open && body.messages.some((message) => message.id === this.thread.parent?.id)) {
                    this.refreshThread();
                }
            }
        } catch {
            // Offline for a moment: try again on the next tick.
        } finally {
            this.schedule(document.hidden ? 15000 : (this.live ? 30000 : 4000));
        }
    },

    merge(list) {
        for (const message of list) {
            const index = this.messages.findIndex((existing) => existing.id === message.id);

            if (index >= 0) {
                this.messages[index] = message;
            } else {
                this.messages.push(message);
            }
        }

        this.messages.sort((a, b) => a.id - b.id);
    },

    replace(message) {
        if (message.parent) {
            const index = this.thread.replies.findIndex((reply) => reply.id === message.id);

            if (index >= 0) {
                this.thread.replies[index] = message;
            }

            return;
        }

        this.merge([message]);

        if (this.thread.parent?.id === message.id) {
            this.thread.parent = message;
        }
    },

    nearEnd() {
        const list = this.$refs.list;

        return ! list || list.scrollHeight - list.scrollTop - list.clientHeight < 120;
    },

    scrollToEnd() {
        const list = this.$refs.list;

        if (list) {
            list.scrollTop = list.scrollHeight;
        }
    },

    /** Show the sender's name and avatar unless the previous message is theirs from a few minutes before. */
    startsGroup(index) {
        const message = this.messages[index];
        const previous = this.messages[index - 1];

        return ! previous || previous.user.id !== message.user.id || previous.day !== message.day || new Date(message.at) - new Date(previous.at) > 5 * 60 * 1000;
    },

    startsDay(index) {
        return index === 0 || this.messages[index - 1].day !== this.messages[index].day;
    },

    async loadOlder() {
        if (! this.hasOlder || this.loadingOlder) {
            return;
        }

        this.loadingOlder = true;
        const list = this.$refs.list;
        const before = list.scrollHeight;

        try {
            const first = this.messages[0]?.id ?? 0;
            const response = await request(`${config.urls.messages}?before=${first}`);
            const body = await response.json();
            this.messages = [...body.messages, ...this.messages];
            this.hasOlder = body.hasOlder;
            this.$nextTick(() => (list.scrollTop = list.scrollHeight - before));
        } finally {
            this.loadingOlder = false;
        }
    },

    onScroll() {
        if (this.$refs.list.scrollTop < 80) {
            this.loadOlder();
        }
    },

    addFiles(fileList, target = 'main') {
        const files = [...fileList].slice(0, 5);

        if (target === 'thread') {
            this.thread.files = [...this.thread.files, ...files].slice(0, 5);
        } else {
            this.files = [...this.files, ...files].slice(0, 5);
        }
    },

    onPaste(event, target = 'main') {
        const files = [...(event.clipboardData?.files ?? [])];

        if (files.length) {
            event.preventDefault();
            this.addFiles(files, target);
        }
    },

    async post(body, files, parent = null) {
        const form = new FormData();
        form.append('body', body);
        files.forEach((file) => form.append('files[]', file));

        if (parent) {
            form.append('parent', parent);
        }

        const response = await request(config.urls.store, 'POST', form);

        if (! response.ok) {
            throw new Error(await firstError(response, 'Could not send. Try again.'));
        }

        return (await response.json()).message;
    },

    async send() {
        if (this.sending || (! this.draft.trim() && ! this.files.length)) {
            return;
        }

        this.sending = true;
        this.error = null;

        try {
            const message = await this.post(this.draft, this.files);
            this.merge([message]);
            this.draft = '';
            this.files = [];
            this.$nextTick(() => {
                this.scrollToEnd();
                this.$refs.composer?.focus();
            });
        } catch (exception) {
            this.error = exception.message || 'Could not send. Check your connection.';
        } finally {
            this.sending = false;
        }
    },

    async openThread(message) {
        this.thread = { open: true, parent: message, replies: [], draft: '', files: [], sending: false, error: null };
        await this.refreshThread();
        this.$nextTick(() => this.$refs.threadComposer?.focus());
    },

    async refreshThread() {
        const response = await request(fill(config.urls.thread, this.thread.parent.ulid));

        if (response.ok) {
            const body = await response.json();
            this.thread.parent = body.parent;
            this.thread.replies = body.replies;
            this.$nextTick(() => {
                const list = this.$refs.threadList;

                if (list) {
                    list.scrollTop = list.scrollHeight;
                }
            });
        }
    },

    async sendReply() {
        if (this.thread.sending || (! this.thread.draft.trim() && ! this.thread.files.length)) {
            return;
        }

        this.thread.sending = true;
        this.thread.error = null;

        try {
            await this.post(this.thread.draft, this.thread.files, this.thread.parent.ulid);
            this.thread.draft = '';
            this.thread.files = [];
            await this.refreshThread();
            this.merge([this.thread.parent]);
        } catch (exception) {
            this.thread.error = exception.message;
        } finally {
            this.thread.sending = false;
        }
    },

    async react(message, emoji) {
        this.picker = null;
        const response = await request(fill(config.urls.react, message.ulid), 'POST', { emoji });

        if (response.ok) {
            this.replace((await response.json()).message);
        }
    },

    startEdit(message) {
        this.editing = message.id;
        this.editText = message.body;
    },

    async saveEdit(message) {
        if (! this.editText.trim()) {
            return;
        }

        const response = await request(fill(config.urls.update, message.ulid), 'PATCH', { body: this.editText });

        if (response.ok) {
            this.replace((await response.json()).message);
            this.editing = null;
        }
    },

    async remove(message) {
        if (! window.confirm('Delete this message for everyone?')) {
            return;
        }

        const response = await request(fill(config.urls.destroy, message.ulid), 'DELETE');

        if (response.ok) {
            this.replace((await response.json()).message);
        }
    },

    copyLink(message) {
        const url = `${window.location.origin}${window.location.pathname}#m-${message.ulid}`;
        navigator.clipboard?.writeText(url);
    },

    /** @mentions: after typing @, suggest colleagues; Enter or Tab picks one. */
    onInput(event, target = 'draft') {
        const field = event.target;
        const before = field.value.slice(0, field.selectionStart);
        const match = before.match(/(?:^|\s)@([\p{L}' .-]{0,30})$/u);

        if (! match) {
            this.mention.open = false;

            return;
        }

        this.mention = { open: true, query: match[1].toLowerCase(), start: before.length - match[1].length - 1, index: 0, target };
    },

    get mentionMatches() {
        if (! this.mention.open) {
            return [];
        }

        return this.people.filter((person) => person.name.toLowerCase().includes(this.mention.query.trim())).slice(0, 6);
    },

    pickMention(person) {
        const key = this.mention.target === 'thread' ? 'thread' : null;
        const value = key ? this.thread.draft : this.draft;
        const field = key ? this.$refs.threadComposer : this.$refs.composer;
        const end = field ? field.selectionStart : value.length;
        const next = `${value.slice(0, this.mention.start)}@${person.name} ${value.slice(end)}`;

        if (key) {
            this.thread.draft = next;
        } else {
            this.draft = next;
        }

        this.mention.open = false;
        this.$nextTick(() => {
            const position = this.mention.start + person.name.length + 2;
            field?.focus();
            field?.setSelectionRange(position, position);
        });
    },

    onKeydown(event, target = 'draft') {
        if (this.mention.open && this.mentionMatches.length && this.mention.target === target) {
            if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
                event.preventDefault();
                const count = this.mentionMatches.length;
                this.mention.index = (this.mention.index + (event.key === 'ArrowDown' ? 1 : count - 1)) % count;

                return;
            }

            if (event.key === 'Enter' || event.key === 'Tab') {
                event.preventDefault();
                this.pickMention(this.mentionMatches[this.mention.index]);

                return;
            }

            if (event.key === 'Escape') {
                this.mention.open = false;

                return;
            }
        }

        if (event.key === 'Enter' && ! event.shiftKey) {
            event.preventDefault();
            target === 'thread' ? this.sendReply() : this.send();
        }
    },

    runSearch() {
        clearTimeout(this.search.timer);

        if (this.search.q.trim().length < 2) {
            this.search.results = [];

            return;
        }

        this.search.timer = setTimeout(async () => {
            const response = await request(`${config.urls.search}?q=${encodeURIComponent(this.search.q)}`);

            if (response.ok) {
                this.search.results = (await response.json()).results;
                this.search.open = true;
            }
        }, 300);
    },

    size(bytes) {
        return bytes > 1048576 ? `${(bytes / 1048576).toFixed(1)} MB` : `${Math.max(1, Math.round(bytes / 1024))} KB`;
    },
});
