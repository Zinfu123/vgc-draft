<?php

namespace App\Http\Middleware;

use App\Actions\GetNotificationDataAction;
use App\Support\DevTools\DevTools;
use Illuminate\Foundation\Inspiring;
use Illuminate\Http\Request;
use Inertia\Middleware;
use Tighten\Ziggy\Ziggy;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        [$message, $author] = str(Inspiring::quotes()->random())->explode('-');

        return [
            ...parent::share($request),
            'flash' => [
                'success' => fn () => $request->session()->get('success'),
                'replayWarnings' => fn () => $request->session()->get('replay_warnings', []),
            ],
            'name' => config('app.name'),
            'quote' => ['message' => trim($message), 'author' => trim($author)],
            'auth' => [
                'user' => $request->user(),
                'isSiteAdmin' => $request->user()?->can('site-admin') ?? false,
            ],
            'ziggy' => fn (): array => $this->ziggyProps($request),
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
            'awsUrl' => config('filesystems.disks.s3.url'),
            'feedbackUrl' => config('app.feedback_url'),
            'devTools' => fn (): ?array => DevTools::enabled() && $request->hasSession() && $request->session()->get(DevTools::SESSION_UNLOCKED, false)
                ? ['isTestUser' => DevTools::isTestUser($request->user())]
                : null,
            'notifications' => fn () => $request->user()
                ? app(GetNotificationDataAction::class)($request->user())
                : null,
        ];
    }

    /**
     * The route list is already on the page through the @routes Blade directive, so only the
     * current location is sent on every visit. SSR has no @routes script and still needs the routes.
     *
     * @return array<string, mixed>
     */
    private function ziggyProps(Request $request): array
    {
        if (! config('inertia.ssr.enabled')) {
            return ['location' => $request->url()];
        }

        return [
            ...(new Ziggy)->toArray(),
            'location' => $request->url(),
        ];
    }
}
