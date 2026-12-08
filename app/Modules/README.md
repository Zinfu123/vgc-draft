# Modules

Each module lives in `app/Modules/{Name}/`:

- `Http/` — controllers. They depend only on `App\Kernel` contracts and `App\Http` form requests.
- `Providers/` — module service provider, listed in `config('modules.providers')`.
- `Audit/` — module auditor for `php artisan module:audit`.
- `Models/`, `Services/`, `Actions/`, `Enums/`, `Support/` — the module's domain code. Services implement the Kernel contracts, bound in `AppServiceProvider`.

Routes live in `routes/web.php`. Deptrac enforces the layers: `ModuleHttp` (Http, Providers, Audit) may depend on `Kernel` only; `ModuleDomain` may depend on `Kernel` and other module domain code.
