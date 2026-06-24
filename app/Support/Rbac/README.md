# RBAC base (deny-by-default)

Built on `spatie/laravel-permission`. Authorisation is **deny-by-default**: a
single `Gate::before` (in `PlatformServiceProvider`) grants the super-admin
everything; every other ability must be a permission a role explicitly holds.
Menus/UI are derived from permissions, never the other way round (B.1#2).

## Usage

```php
// Define a domain policy:
use App\Support\Rbac\Policies\BasePolicy;
class ReceiptPolicy extends BasePolicy {
    public function create(User $u): bool { return $this->permits($u, 'fees.receipt.create'); }
}

// Check (server-side, on every action):
$user->can('create', Receipt::class);
```

`permits()` requires the user to be active **and** hold the permission — nothing
else grants access.

## Seeded roles (Part C.2)

Super Admin · School Admin · Accounts/Cashier · Academic Coordinator · Teacher ·
Admission Clerk · Store Manager · Parent · Student. See `Roles` / `Permissions`
(platform-level grants); business slices register their own domain permissions.

**Files:** `Roles`, `Permissions`, `Policies/BasePolicy`, `Policies/SchoolPolicy`,
`database/seeders/RbacSeeder.php`.
