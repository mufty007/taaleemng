<?php

namespace App\Support\Auth;

use App\Models\School;
use App\Models\User;
use Illuminate\Contracts\Session\Session;
use Illuminate\Http\Request;
use Illuminate\Routing\Router;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * The page Laravel remembers when it bounces a guest to the login form ("url.intended").
 *
 * On a shared office computer that page often belongs to whoever used the browser last:
 * their session ran out, or they logged out and the tab was refreshed. Sending the next
 * person there ends on a 404 (a platform page, or another school), so it is dropped when
 * the person now signing in can't open it, and they land on their own home instead.
 */
final class IntendedUrl
{
    private const KEY = 'url.intended';

    public static function forgetUnlessOpenTo(User $user, Session $session): void
    {
        $url = $session->get(self::KEY);

        if (is_string($url) && ! self::isOpenTo($url, $user)) {
            $session->forget(self::KEY);
        }
    }

    private static function isOpenTo(string $url, User $user): bool
    {
        try {
            $route = app(Router::class)->getRoutes()->match(Request::create($url));
        } catch (HttpException) {
            return false;
        }

        $name = (string) $route->getName();

        if (str_starts_with($name, 'platform.')) {
            return (bool) $user->is_platform_admin;
        }

        if (! str_starts_with($name, 'school.')) {
            return true;
        }

        $slug = $route->parameter('school');
        $school = $slug instanceof School ? $slug : School::query()->where('slug', $slug)->first();

        return $school !== null && $user->canAccessSchool($school);
    }
}
