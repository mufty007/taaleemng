import { echo } from './echo';

/**
 * Listen for "something changed" pings (App\Events\LivePing) on the signed-in person's own
 * private channel. `onPing` gets the event's data; `onState` hears whether the socket is
 * connected, so pages can poll less while it is. Returns a function that stops listening.
 * Without Reverb (no key at build time) nothing happens and pages keep polling.
 */
export function listen(userId, event, onPing, onState = () => {}) {
    let stopped = false;
    let cleanup = () => {};

    echo.then((instance) => {
        if (! instance || stopped || ! userId) {
            return;
        }

        const name = `App.Models.User.${userId}`;
        const channel = instance.private(name).listen(`.${event}`, onPing);
        const connection = instance.connector?.pusher?.connection;
        const report = () => onState(connection?.state === 'connected');
        connection?.bind('state_change', report);
        report();

        cleanup = () => {
            channel.stopListening(`.${event}`, onPing);
            connection?.unbind('state_change', report);
        };
    });

    return () => {
        stopped = true;
        cleanup();
    };
}
