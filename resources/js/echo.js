/**
 * Live updates over Laravel Reverb. The Reverb key is baked in at build time
 * (VITE_REVERB_APP_KEY); a build without it leaves Echo off, so a server that
 * isn't running Reverb yet still works and screens keep polling instead.
 * Pusher throws when it has no key, and since this module runs before Alpine
 * starts, creating Echo unconditionally would stop every page's scripts.
 *
 * Echo and Pusher load in their own chunk, so pages only download them when
 * Reverb is on. `echo` resolves to the Echo instance, or null when it's off.
 */
const key = import.meta.env.VITE_REVERB_APP_KEY;

export const echo = key
    ? Promise.all([import('laravel-echo'), import('pusher-js')]).then(([{ default: Echo }, { default: Pusher }]) => {
          window.Pusher = Pusher;
          window.Echo = new Echo({
              broadcaster: 'reverb',
              key,
              wsHost: import.meta.env.VITE_REVERB_HOST,
              wsPort: import.meta.env.VITE_REVERB_PORT ?? 80,
              wssPort: import.meta.env.VITE_REVERB_PORT ?? 443,
              forceTLS: (import.meta.env.VITE_REVERB_SCHEME ?? 'https') === 'https',
              enabledTransports: ['ws', 'wss'],
          });

          return window.Echo;
      })
    : Promise.resolve(null);
