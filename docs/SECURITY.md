# Security Specification

## 1. Overview

This document outlines the security architecture, threat model, and security requirements for the CMB ECOM Multi-Platform system. Security is a critical concern for a multi-tenant e-commerce platform handling sensitive business data and integration with external platforms.

---

## 2. Security Architecture

### 2.1 Security Layers

```
┌─────────────────────────────────────────────────────────────────────────────┐
│                    SECURITY ARCHITECTURE                                            │
└─────────────────────────────────────────────────────────────────────────────┘

┌─────────────────────────────────────────────────────────────────────────────┐
│                         EDGE SECURITY                                           │
│  • WAF (Cloudflare/AWS WAF)                                                │
│  • DDoS Protection                                                          │
│  • Rate Limiting at Edge                                                     │
│  • Geo-blocking (optional)                                                   │
└─────────────────────────────────────────────────────────────────────────────┘
                                    │
                                    ▼
┌─────────────────────────────────────────────────────────────────────────────┐
│                         APPLICATION SECURITY                                   │
│  • Authentication (OAuth2, JWT)                                              │
│  • Authorization (RBAC, Policies)                                            │
│  • Input Validation & Sanitization                                          │
│  • CSRF Protection                                                           │
│  • XSS Prevention                                                            │
│  • SQL Injection Prevention (Eloquent ORM)                                    │
└─────────────────────────────────────────────────────────────────────────────┘
                                    │
                                    ▼
┌─────────────────────────────────────────────────────────────────────────────┐
│                         DATA SECURITY                                         │
│  • Encryption at Rest (AES-256)                                              │
│  • Encryption in Transit (TLS 1.3)                                           │
│  • Tenant Isolation                                                          │
│  • Sensitive Data Masking                                                    │
│  • Secure Credential Storage                                                 │
└─────────────────────────────────────────────────────────────────────────────┘
                                    │
                                    ▼
┌─────────────────────────────────────────────────────────────────────────────┐
│                         INFRASTRUCTURE SECURITY                               │
│  • VPC/Private Subnets                                                      │
│  • IAM Roles (Least Privilege)                                               │
│  • Secrets Management (AWS Secrets Manager)                                   │
│  • Audit Logging                                                             │
│  • Network Segmentation                                                      │
└─────────────────────────────────────────────────────────────────────────────┘
```

---

## 3. Threat Model

### 3.1 STRIDE Analysis

| Threat Category | Description | Attack Vector | Mitigation |
|----------------|-------------|--------------|------------|
| **Spoofing** | Impersonating users or systems | Stolen credentials, session hijacking | MFA, JWT with short expiry, token binding |
| **Tampering** | Modifying data unauthorized | SQL injection, API manipulation | Integrity checks, signed requests |
| **Repudiation** | Denying actions performed | No audit trail | Immutable audit logs, digital signatures |
| **Information Disclosure** | Exposing sensitive data | Data breaches, weak encryption | Encryption, access controls, data masking |
| **Denial of Service** | Making service unavailable | DDoS, resource exhaustion | Rate limiting, auto-scaling, CDN |
| **Elevation of Privilege** | Gaining unauthorized access | Privilege escalation attacks | RBAC, principle of least privilege |

### 3.2 Data Flow Threats

```
┌─────────────────────────────────────────────────────────────────────────────┐
│                    DATA FLOW THREAT ANALYSIS                                      │
└─────────────────────────────────────────────────────────────────────────────┘

[User Browser] ──────► [Load Balancer] ──────► [API Server] ──────► [Database]
     │                       │                       │                       │
     ▼                       ▼                       ▼                       ▼
• XSS Attack         • DDoS             • Injection           • SQL Injection
• CSRF              • MITM             • Auth Bypass         • Data Breach
• Session Hijack     • SSL Strip         • Privilege Escalate  • Data Tamper
```

### 3.3 Critical Assets

| Asset | Classification | Risk Level | Protection |
|-------|----------------|------------|------------|
| User credentials | Secret | Critical | bcrypt hashing, MFA |
| OAuth tokens | Secret | Critical | Encrypted storage, short expiry |
| Platform API keys | Secret | Critical | Secrets Manager, audit logging |
| Customer PII | Confidential | High | Encryption, access control |
| Business data | Internal | Medium | RBAC, audit logs |
| System configuration | Internal | Medium | Version control, access control |

---

## 4. Authentication Security

### 4.1 JWT Configuration

```php
// JWT Configuration
config([
    'jwt.ttl' => 60, // 1 hour
    'jwt.refresh_ttl' => 20160, // 14 days
    'jwt.algo' => 'RS256', // RSA for better key management
]);

// Token structure
{
    "iss": "cmb-ecom.com",
    "sub": "user-uuid",
    "iat": 1715155800,
    "exp": 1715159400,
    "tenant_id": "tenant-uuid",
    "roles": ["admin"],
    "jti": "unique-token-id"
}
```

### 4.2 Token Security

| Practice | Implementation |
|----------|---------------|
| Short-lived access tokens | 1 hour expiry |
| Long-lived refresh tokens | 14 days, stored server-side |
| Token blacklisting | Redis-based for fast revocation |
| Token rotation | New refresh token on each use |
| Secure storage | HttpOnly cookies, no localStorage |

### 4.3 Multi-Factor Authentication (MFA)

```php
// MFA Methods supported
[
    'totp' => 'Time-based One-Time Password (Google Authenticator)',
    'email' => 'Email verification code',
    'sms' => 'SMS verification code (optional)',
];

// MFA verification
public function verifyMFA(string $code, string $method): bool
{
    return match($method) {
        'totp' => $this->verifyTOTP($code),
        'email' => $this->verifyEmailCode($code),
        'sms' => $this->verifySMSCode($code),
    };
}
```

### 4.4 OAuth Security

| OAuth Flow | Security Measure |
|------------|----------------|
| Authorization Code | PKCE for public clients |
| State Parameter | One-time, cryptographically random |
| Code Exchange | Immediate, server-to-server |
| Token Storage | Encrypted in database |
| Refresh Tokens | One-time use, rotation |

---

## 5. Authorization Security

### 5.1 Role-Based Access Control (RBAC)

```php
// Roles and Permissions
[
    'owner' => [
        'users.*',
        'stores.*',
        'orders.*',
        'products.*',
        'inventory.*',
        'settings.*',
        'billing.*',
    ],
    'admin' => [
        'users.*',
        'stores.*',
        'orders.*',
        'products.*',
        'inventory.*',
        'settings.view',
    ],
    'manager' => [
        'orders.*',
        'products.create',
        'products.update',
        'products.view',
        'inventory.*',
    ],
    'staff' => [
        'orders.view',
        'orders.update',
        'orders.print',
        'inventory.view',
    ],
];
```

### 5.2 Tenant Isolation

```php
// Multi-tenant authorization
class TenantAuthorization
{
    // Every model query automatically scoped to tenant
    public function authorize(User $user, string $action, Model $model): bool
    {
        // Check role permission
        if (!$user->hasPermission($action, $model)) {
            return false;
        }

        // Check tenant ownership
        if ($model->tenant_id !== $user->tenant_id) {
            return false;
        }

        return true;
    }
}
```

### 5.3 API Authorization

```php
// API Policy
class OrderPolicy
{
    public function view(User $user, Order $order): bool
    {
        return $user->tenant_id === $order->tenant_id
            && $user->hasPermission('orders.view');
    }

    public function update(User $user, Order $order): bool
    {
        // Cannot update shipped orders
        if ($order->isShipped()) {
            return false;
        }
        
        return $user->tenant_id === $order->tenant_id
            && $user->hasPermission('orders.update');
    }
}
```

---

## 6. Data Security

### 6.1 Encryption Standards

| Data Type | Encryption | Key Management |
|-----------|------------|-----------------|
| Database | AES-256-GCM | AWS KMS |
| TLS | TLS 1.3 | Auto-managed |
| Passwords | bcrypt (cost 12) | N/A (one-way) |
| API Keys | AES-256-GCM | AWS Secrets Manager |
| OAuth Tokens | AES-256-GCM | AWS KMS |
| Backups | AES-256 | AWS KMS |

### 6.2 Sensitive Data Handling

```php
// Sensitive fields encrypted in database
class StoreConnection extends Model
{
    protected $casts = [
        'access_token' => 'encrypted',
        'refresh_token' => 'encrypted',
        'api_secret' => 'encrypted',
    ];
}

// Log masking
Log::info('API call', [
    'token' => Mask::creditCard($token), // mask sensitive data
    'amount' => $amount,
]);
```

### 6.3 Data Retention

| Data Type | Retention | Disposal |
|----------|-----------|----------|
| Audit logs | 2 years | Secure delete |
| Order data | 7 years | Secure delete (legal) |
| Customer PII | Per policy | Secure delete |
| Session data | 24 hours | Auto-delete |
| Temp files | 7 days | Auto-delete |

---

## 7. API Security

### 7.1 Rate Limiting

```php
// Rate limits per tier
[
    'free' => [
        'api' => '60/minute',
        'orders.create' => '10/hour',
    ],
    'pro' => [
        'api' => '300/minute',
        'orders.create' => '100/hour',
    ],
    'enterprise' => [
        'api' => '1000/minute',
        'orders.create' => 'unlimited',
    ],
];

// Implementation
Route::middleware('throttle:api')->group(function () {
    // Routes...
});
```

### 7.2 Input Validation

```php
// Sanitization pipeline
class SanitizeInput
{
    public function handle(Request $request, Closure $next)
    {
        $input = $request->all();
        
        foreach ($input as $key => $value) {
            if (is_string($value)) {
                $input[$key] = $this->sanitize($value);
            }
        }
        
        $request->replace($input);
        return $next($request);
    }
    
    private function sanitize(string $value): string
    {
        return htmlspecialchars(
            strip_tags($value),
            ENT_QUOTES | ENT_HTML5,
            'UTF-8'
        );
    }
}
```

### 7.3 Webhook Signature Verification

```php
// TikTok webhook verification
class TikTokWebhookController extends Controller
{
    public function handle(Request $request)
    {
        $signature = $request->header('X-TikTok-Signature');
        $payload = $request->getContent();
        
        // Verify signature
        $expected = hash_hmac('sha256', $payload, config('tiktok.webhook_secret'));
        
        if (!hash_equals($expected, $signature)) {
            Log::warning('Invalid webhook signature', [
                'ip' => $request->ip(),
                'payload_hash' => md5($payload),
            ]);
            return response('Unauthorized', 401);
        }
        
        // Process webhook
        return $this->processWebhook($request);
    }
}
```

---

## 8. Infrastructure Security

### 8.1 Network Security

```yaml
# VPC Configuration
vpc:
  cidr: 10.0.0.0/16
  
subnets:
  public:
    - 10.0.1.0/24  # Load balancers
    - 10.0.2.0/24  # NAT Gateway
  private:
    - 10.0.10.0/24 # Application servers
    - 10.0.20.0/24 # Database (no public access)
  data:
    - 10.0.30.0/24 # Redis, Cache
```

### 8.2 Secrets Management

```php
// AWS Secrets Manager integration
class SecretsManager
{
    public function getSecret(string $name): ?string
    {
        return Cache::remember("secret:{$name}", 300, function () use ($name) {
            $result = $this->client->getSecretValue([
                'SecretId' => $name,
            ]);
            
            return $result['SecretString'] ?? null;
        });
    }
}

// Environment variables never in code
// All secrets fetched from Secrets Manager at runtime
```

### 8.3 Audit Logging

```php
// Audit event structure
class AuditLog
{
    public function log(
        string $action,
        User $user,
        Model $model,
        array $changes = []
    ): void {
        Audit::create([
            'tenant_id' => $user->tenant_id,
            'user_id' => $user->id,
            'action' => $action,
            'model_type' => get_class($model),
            'model_id' => $model->id,
            'changes' => $changes,
            'ip_address' => request()->ip(),
            'user_agent' => request()->userAgent(),
            'timestamp' => now(),
        ]);
    }
}
```

---

## 9. Compliance Requirements

### 9.1 Data Protection

| Requirement | Implementation |
|-------------|-----------------|
| GDPR Compliance | Data export, deletion, consent |
| PDPA (Vietnam) | Consent management, data handling |
| PCI DSS (if storing cards) | Tokenization, compliance audit |

### 9.2 Security Monitoring

| Metric | Threshold | Alert |
|--------|-----------|-------|
| Failed login attempts | > 5/user/minute | Alert |
| API errors | > 5% of requests | Alert |
| Auth token failures | > 1% of requests | Alert |
| Data exfiltration attempts | Any | Critical Alert |

### 9.3 Incident Response

```php
// Incident severity levels
[
    'critical' => [
        'response_time' => '15 minutes',
        'escalation' => 'Security team + CTO',
        'examples' => ['Data breach', 'System compromise'],
    ],
    'high' => [
        'response_time' => '1 hour',
        'escalation' => 'Security team + Engineering lead',
        'examples' => ['Unauthorized access', 'Service disruption'],
    ],
    'medium' => [
        'response_time' => '4 hours',
        'escalation' => 'Engineering team',
        'examples' => ['Failed security control', 'Policy violation'],
    ],
    'low' => [
        'response_time' => '24 hours',
        'escalation' => 'Security team',
        'examples' => ['Minor anomaly', 'Near-miss'],
    ],
];
```

---

## 10. Security Checklist

### Pre-Deployment

- [ ] All secrets in Secrets Manager
- [ ] MFA enabled for all admin accounts
- [ ] Security headers configured (CSP, HSTS, X-Frame-Options)
- [ ] Rate limiting enabled on all APIs
- [ ] Audit logging enabled
- [ ] Database encryption at rest enabled
- [ ] TLS 1.3 configured
- [ ] WAF rules deployed
- [ ] DDoS protection enabled

### Code Review

- [ ] No hardcoded credentials
- [ ] No SQL queries using string concatenation
- [ ] All user input validated and sanitized
- [ ] Authentication required on all protected routes
- [ ] Authorization checked on all operations
- [ ] Sensitive data masked in logs
- [ ] No sensitive data in URLs

### Testing

- [ ] Penetration testing annually
- [ ] Vulnerability scanning monthly
- [ ] Dependency scanning (Snyk/Dependabot)
- [ ] Security unit tests for auth/authz
- [ ] API security tests

---

## 11. Related Documents

- [ARCHITECTURE.md](./ARCHITECTURE.md) - Security architecture diagram
- [DATABASE.md](./DATABASE.md) - Data encryption design
- [SPEC-auth.md](./modules/SPEC-auth.md) - Authentication implementation

---

**Document Version:** 1.0.0
**Last Updated:** 2026-05-08
