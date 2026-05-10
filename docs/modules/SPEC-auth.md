# Module: Authentication & Multi-Tenant

## 1. Overview

This module handles user authentication, SSO integration, and multi-tenant isolation for the CMB ECOM platform.

---

## 2. Features

### 2.1 Authentication Methods

| Method | Status | Description |
|--------|--------|-------------|
| Email/Password | Required | Traditional login |
| Google OAuth | Required | Google SSO |
| GitHub OAuth | Required | GitHub SSO |
| TikTok OAuth | Future | TikTok Seller login |

### 2.2 User Roles

| Role | Permissions |
|------|-------------|
| Owner | Full access, manage billing, manage users |
| Admin | Full access except billing |
| Manager | Manage products, orders, view reports |
| Staff | View/edit orders, process shipments |

---

## 3. User Flows

### 3.1 Registration Flow

```mermaid
sequenceDiagram
    User->>Frontend: Register (email, name, password)
    Frontend->>API: POST /auth/register
    API->>Database: Create tenant
    API->>Database: Create user
    API->>Email: Send verification email
    API->>Frontend: Return token
    Frontend->>Dashboard: Redirect to dashboard
```

### 3.2 SSO Flow

```mermaid
sequenceDiagram
    User->>Frontend: Click "Login with Google"
    Frontend->>API: GET /auth/oauth/google
    API->>Google: Redirect to OAuth
    Google->>User: Login form
    User->>Google: Enter credentials
    Google->>API: OAuth callback with code
    API->>Google: Exchange code for tokens
    API->>Database: Find or create user
    API->>Frontend: Return JWT token
```

---

## 4. Multi-Tenant Architecture

### 4.1 Tenant Model

```php
class Tenant extends Model
{
    public function users(): HasMany;
    public function stores(): HasMany;
    public function products(): HasMany;
    public function warehouses(): HasMany;
    public function orders(): HasMany;
}
```

### 4.2 Tenant Isolation

```php
// Global scope automatically applied
trait BelongsToTenant
{
    protected static function bootBelongsToTenant(): void
    {
        static::addGlobalScope('tenant', function (Builder $builder) {
            if ($tenant = TenantContext::getCurrent()) {
                $builder->where('tenant_id', $tenant->id);
            }
        });

        static::creating(function ($model) {
            if (!$model->tenant_id) {
                $model->tenant_id = TenantContext::getCurrent()?->id;
            }
        });
    }
}
```

### 4.3 Tenant Middleware

```php
class TenantMiddleware
{
    public function handle(Request $request, Closure $next)
    {
        $user = $request->user();

        if (!$user || !$user->tenant_id) {
            return response()->json([
                'success' => false,
                'error' => ['code' => 'NO_TENANT', 'message' => 'No tenant association']
            ], 403);
        }

        TenantContext::setTenant($user->tenant);

        return $next($request);
    }
}
```

---

## 5. API Endpoints

| Method | Endpoint | Description |
|--------|----------|-------------|
| POST | `/auth/register` | Register new tenant + user |
| POST | `/auth/login` | Login with email/password |
| POST | `/auth/logout` | Logout current user |
| GET | `/auth/oauth/{provider}` | Initiate OAuth flow |
| GET | `/auth/oauth/{provider}/callback` | OAuth callback |
| POST | `/auth/refresh` | Refresh access token |
| GET | `/auth/me` | Get current user info |
| PUT | `/auth/me` | Update current user |
| POST | `/auth/password/reset` | Request password reset |
| PUT | `/auth/password` | Update password |

---

## 6. Security Requirements

- JWT tokens with 1-hour expiry
- Refresh tokens with 7-day expiry
- Password hashing: bcrypt (cost factor 12)
- Rate limiting: 5 failed attempts per 15 minutes
- OAuth state validation to prevent CSRF
- Tenant ID validation on every request

---

## 7. File Structure

```
app/
├── Http/
│   ├── Controllers/Api/Auth/
│   │   ├── AuthController.php
│   │   └── OAuthController.php
│   └── Middleware/
│       └── TenantMiddleware.php
├── Models/
│   ├── Tenant.php
│   └── User.php
├── Services/
│   └── Auth/
│       ├── AuthService.php
│       ├── TenantService.php
│       └── SSOService.php
└── Traits/
    └── BelongsToTenant.php
```

---

## 8. Acceptance Criteria

- [ ] Users can register with email/password
- [ ] Users can login with email/password
- [ ] Users can login with Google OAuth
- [ ] Users can login with GitHub OAuth
- [ ] JWT tokens are issued on login
- [ ] Refresh tokens work correctly
- [ ] Tenant data is isolated from other tenants
- [ ] User roles are enforced
- [ ] Password reset flow works
- [ ] Rate limiting prevents brute force

---

**Document Version:** 1.0.0
**Last Updated:** 2026-05-07
