import { sendJson } from '../http';

/**
 * The class timetable grid. Choosing a subject for a period saves it straight away;
 * if the teacher is busy in another class then, the choice is undone with a message.
 */
export default ({ url, slots }) => ({
    slots,
    previous: { ...slots },
    teachers: {},
    saving: false,
    savedAt: null,
    error: null,
    errorKey: null,
    freeSlots: [],

    init() {
        const data = this.$root.querySelector('[data-teachers]');
        this.teachers = data ? JSON.parse(data.textContent) : {};
    },

    count(classSubjectId) {
        return Object.values(this.slots).filter((value) => value === classSubjectId).length;
    },

    async save(day, periodId, select) {
        const key = `${day}-${periodId}`;
        const value = select.value;
        this.saving = true;
        this.error = null;
        this.errorKey = null;
        this.freeSlots = [];

        try {
            const response = await sendJson(url, 'PUT', { day, period_id: periodId, class_subject_id: value || null });
            const body = await response.json().catch(() => ({}));

            if (! response.ok) {
                this.error = Object.values(body.errors ?? {})[0]?.[0] ?? body.message ?? 'Could not save. Please try again.';
                this.errorKey = key;
                this.freeSlots = body.free_slots ?? [];
                this.slots[key] = this.previous[key] ?? '';
                select.value = this.slots[key];

                return;
            }

            this.previous[key] = value;
            this.savedAt = new Date().toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' });
        } catch {
            this.error = 'You seem to be offline. Choose the subject again to retry.';
            this.errorKey = key;
            this.slots[key] = this.previous[key] ?? '';
            select.value = this.slots[key];
        } finally {
            this.saving = false;
        }
    },
});
