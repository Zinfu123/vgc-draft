# V2 backend modules

Each module lives in `app/Modules/V2/{Name}/` with:

- `Http/` — controllers, form requests, resources
- `Domain/` — models, actions, services (internal)
- `Providers/` — service provider
- `Audit/` — module auditor for `php artisan module:audit`

Routes live in `routes/web.php`. Register a module's provider in `config('modules.v2.providers')`. Controllers depend only on `App\Kernel` contracts and `App\Http` form requests (enforced by deptrac).
