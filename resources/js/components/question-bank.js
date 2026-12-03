/**
 * "Add from question bank": filter the school's banked questions, tick some, and add them
 * to the question builder on the page (which listens for `question-bank-add`).
 */
export default ({ url, subject = '', level = '' }) => ({
    filters: { subject: subject ? String(subject) : '', level: level ? String(level) : '', topic: '', type: '', q: '' },
    items: [],
    topics: [],
    picked: [],
    loading: false,
    loaded: false,
    error: null,
    searchTimer: null,

    init() {
        this.onOpen = (event) => {
            if (event.detail === 'question-bank' && ! this.loaded) {
                this.load();
            }
        };
        window.addEventListener('open-drawer', this.onOpen);
    },

    destroy() {
        window.removeEventListener('open-drawer', this.onOpen);
        clearTimeout(this.searchTimer);
    },

    async load() {
        this.loading = true;
        this.error = null;

        try {
            const params = new URLSearchParams(Object.entries(this.filters).filter(([, value]) => value !== ''));
            const response = await fetch(`${url}?${params}`, { headers: { Accept: 'application/json' } });

            if (! response.ok) {
                throw new Error();
            }

            const body = await response.json();
            this.items = body.items;
            this.topics = body.topics;
            this.loaded = true;
            this.picked = this.picked.filter((id) => this.items.some((item) => item.id === id));
        } catch {
            this.error = 'Could not load the question bank. Check your connection and try again.';
        } finally {
            this.loading = false;
        }
    },

    changed(field) {
        if (field === 'subject') {
            this.filters.topic = '';
        }

        clearTimeout(this.searchTimer);
        this.searchTimer = setTimeout(() => this.load(), field === 'q' ? 350 : 0);
    },

    toggle(id) {
        this.picked = this.picked.includes(id) ? this.picked.filter((value) => value !== id) : [...this.picked, id];
    },

    get allPicked() {
        return this.items.length > 0 && this.items.every((item) => this.picked.includes(item.id));
    },

    toggleAll() {
        this.picked = this.allPicked ? [] : this.items.map((item) => item.id);
    },

    add() {
        const questions = this.items.filter((item) => this.picked.includes(item.id)).map((item) => item.question);

        if (! questions.length) {
            return;
        }

        window.dispatchEvent(new CustomEvent('question-bank-add', { detail: questions }));
        window.dispatchEvent(new CustomEvent('close-drawer', { detail: 'question-bank' }));
        this.picked = [];
    },
});
