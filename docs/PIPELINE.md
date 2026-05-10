# CI/CD Pipeline

## 1. Overview

This document describes the continuous integration and deployment pipeline for the CMB ECOM Multi-Platform system.

---

## 2. Pipeline Architecture

```mermaid
flowchart TD
    subgraph GitHub["GitHub Repository"]
        A[Push / PR]
    end

    subgraph CI["CI Pipeline"]
        B[Checkout Code]
        C[Install Dependencies]
        D[Lint & Type Check]
        E[Unit Tests]
        F[Build]
        G[Security Scan]
    end

    subgraph Staging["Staging Environment"]
        H[Deploy to Staging]
        I[E2E Tests]
        J[Smoke Tests]
    end

    subgraph Production["Production Environment"]
        K[Deploy to Production]
        L[Health Check]
        M[Notify]
    end

    A --> B
    B --> C
    C --> D
    D --> E
    E --> F
    F --> G
    G --> H
    H --> I
    I --> J
    J -->|Success| K
    J -->|Failure| M
    K --> L
    L -->|Success| M
    L -->|Failure| N[Rollback]
```

---

## 3. GitHub Actions Workflows

### 3.1 CI Pipeline (.github/workflows/ci.yml)

```yaml
name: CI Pipeline

on:
  push:
    branches: [main, develop]
  pull_request:
    branches: [main, develop]

env:
  PHP_VERSION: '8.2'
  NODE_VERSION: '20'

jobs:
  # ============================================
  # Backend (Laravel)
  # ============================================
  backend-lint:
    name: Backend Lint
    runs-on: ubuntu-latest
    
    steps:
      - uses: actions/checkout@v4

      - name: Setup PHP
        uses: shivammathur/setup-php@v2
        with:
          php-version: ${{ env.PHP_VERSION }}
          extensions: pgsql, redis
          coverage: none

      - name: Cache Composer
        uses: actions/cache@v3
        with:
          path: ~/.composer/cache
          key: composer-${{ runner.os }}-${{ hashFiles('**/composer.lock') }}

      - name: Install Dependencies
        working-directory: backend
        run: composer install --no-interaction --prefer-dist

      - name: PHPStan Analysis
        working-directory: backend
        run: ./vendor/bin/phpstan analyse --no-progress

      - name: PHP CS Fixer
        working-directory: backend
        run: ./vendor/bin/php-cs-fixer fix --dry-run --diff

  backend-tests:
    name: Backend Tests
    runs-on: ubuntu-latest
    needs: backend-lint
    
    services:
      postgres:
        image: postgres:15
        env:
          POSTGRES_DB: cmb_test
          POSTGRES_USER: test
          POSTGRES_PASSWORD: test
        ports:
          - 5432:5432

      redis:
        image: redis:7-alpine
        ports:
          - 6379:6379

    steps:
      - uses: actions/checkout@v4

      - name: Setup PHP
        uses: shivammathur/setup-php@v2
        with:
          php-version: ${{ env.PHP_VERSION }}
          extensions: pgsql, redis
          coverage: pcov

      - name: Cache Composer
        uses: actions/cache@v3
        with:
          path: ~/.composer/cache
          key: composer-${{ runner.os }}-${{ hashFiles('**/composer.lock') }}

      - name: Install Dependencies
        working-directory: backend
        run: composer install --no-interaction --prefer-dist

      - name: Run Migrations
        working-directory: backend
        env:
          DB_CONNECTION: pgsql
          DB_HOST: 127.0.0.1
          DB_DATABASE: cmb_test
          DB_USERNAME: test
          DB_PASSWORD: test
        run: php artisan migrate --force

      - name: Run Tests
        working-directory: backend
        env:
          DB_CONNECTION: pgsql
          DB_HOST: 127.0.0.1
          DB_DATABASE: cmb_test
          DB_USERNAME: test
          DB_PASSWORD: test
          REDIS_HOST: 127.0.0.1
        run: php artisan test --coverage

      - name: Upload Coverage
        uses: codecov/codecov-action@v3
        with:
          files: ./backend/coverage/lcov.info
          directory: ./backend

  # ============================================
  # Frontend (React)
  # ============================================
  frontend-lint:
    name: Frontend Lint
    runs-on: ubuntu-latest
    
    steps:
      - uses: actions/checkout@v4

      - name: Setup Node
        uses: actions/setup-node@v4
        with:
          node-version: ${{ env.NODE_VERSION }}
          cache: 'npm'
          cache-dependency-path: frontend/package-lock.json

      - name: Install Dependencies
        working-directory: frontend
        run: npm ci

      - name: ESLint
        working-directory: frontend
        run: npm run lint

      - name: Type Check
        working-directory: frontend
        run: npm run type-check

  frontend-tests:
    name: Frontend Tests
    runs-on: ubuntu-latest
    needs: frontend-lint

    steps:
      - uses: actions/checkout@v4

      - name: Setup Node
        uses: actions/setup-node@v4
        with:
          node-version: ${{ env.NODE_VERSION }}
          cache: 'npm'
          cache-dependency-path: frontend/package-lock.json

      - name: Install Dependencies
        working-directory: frontend
        run: npm ci

      - name: Run Tests
        working-directory: frontend
        run: npm run test -- --coverage

      - name: Upload Coverage
        uses: codecov/codecov-action@v3

  # ============================================
  # Build
  # ============================================
  build:
    name: Build Docker Images
    runs-on: ubuntu-latest
    needs: [backend-tests, frontend-tests]
    if: github.ref == 'refs/heads/main'

    steps:
      - uses: actions/checkout@v4

      - name: Login to Container Registry
        uses: docker/login-action@v3
        with:
          registry: ghcr.io
          username: ${{ github.actor }}
          password: ${{ secrets.GITHUB_TOKEN }}

      - name: Build and Push Backend
        uses: docker/build-push-action@v5
        with:
          context: ./backend
          push: true
          tags: |
            ghcr.io/${{ github.repository }}/backend:${{ github.sha }}
            ghcr.io/${{ github.repository }}/backend:latest
          cache-from: type=gha
          cache-to: type=gha,mode=max

      - name: Build and Push Frontend
        uses: docker/build-push-action@v5
        with:
          context: ./frontend
          push: true
          tags: |
            ghcr.io/${{ github.repository }}/frontend:${{ github.sha }}
            ghcr.io/${{ github.repository }}/frontend:latest
          cache-from: type=gha
          cache-to: type=gha,mode=max
```

### 3.2 Deploy Pipeline (.github/workflows/deploy.yml)

```yaml
name: Deploy

on:
  workflow_run:
    workflows: ["CI Pipeline"]
    types: [completed]
    branches: [main]

jobs:
  deploy-staging:
    name: Deploy to Staging
    runs-on: ubuntu-latest
    if: ${{ github.event.workflow_run.conclusion == 'success' }}

    environment: staging

    steps:
      - name: Checkout
        uses: actions/checkout@v4

      - name: Configure AWS Credentials
        uses: aws-actions/configure-aws-credentials@v4
        with:
          aws-access-key-id: ${{ secrets.AWS_ACCESS_KEY_ID }}
          aws-secret-access-key: ${{ secrets.AWS_SECRET_ACCESS_KEY }}
          aws-region: ap-southeast-1

      - name: Deploy to ECS
        run: |
          aws ecs update-service \
            --cluster cmb-ecom-staging \
            --service backend-api \
            --force-new-deployment

      - name: Wait for Deployment
        run: |
          aws ecs wait services-stable \
            --cluster cmb-ecom-staging \
            --services backend-api

  deploy-production:
    name: Deploy to Production
    runs-on: ubuntu-latest
    needs: deploy-staging

    environment:
      name: production
      url: https://api.cmb-ecom.com

    steps:
      - name: Checkout
        uses: actions/checkout@v4

      - name: Configure AWS Credentials
        uses: aws-actions/configure-aws-credentials@v4
        with:
          aws-access-key-id: ${{ secrets.AWS_ACCESS_KEY_ID }}
          aws-secret-access-key: ${{ secrets.AWS_SECRET_ACCESS_KEY }}
          aws-region: ap-southeast-1

      - name: Deploy to ECS
        run: |
          aws ecs update-service \
            --cluster cmb-ecom-production \
            --service backend-api \
            --force-new-deployment

      - name: Wait for Deployment
        run: |
          aws ecs wait services-stable \
            --cluster cmb-ecom-production \
            --services backend-api

      - name: Notify Slack
        if: always()
        uses: slackapi/slack-github-action@v1
        with:
          payload: |
            {
              "text": "Production deployment ${{ job.status }}",
              "blocks": [
                {
                  "type": "section",
                  "text": {
                    "type": "mrkdwn",
                    "text": "*Deployment Status*: ${{ job.status }}"
                  }
                }
              ]
            }
        env:
          SLACK_WEBHOOK_URL: ${{ secrets.SLACK_WEBHOOK_URL }}
```

### 3.3 Sync Jobs Pipeline (.github/workflows/sync.yml)

```yaml
name: Sync Jobs

on:
  schedule:
    - cron: '*/5 * * * *'  # Every 5 minutes
    - cron: '*/15 * * * *' # Every 15 minutes
  workflow_dispatch:

jobs:
  sync-orders:
    name: Sync Orders from TikTok
    runs-on: ubuntu-latest

    steps:
      - name: Trigger Sync
        run: |
          curl -X POST "${{ secrets.INTERNAL_API }}/jobs/sync-orders" \
            -H "Authorization: Bearer ${{ secrets.SERVICE_TOKEN }}"
            -H "Content-Type: application/json" \
            -d '{"stores": "active"}'

  sync-inventory:
    name: Sync Inventory to TikTok
    runs-on: ubuntu-latest

    steps:
      - name: Trigger Inventory Sync
        run: |
          curl -X POST "${{ secrets.INTERNAL_API }}/jobs/sync-inventory" \
            -H "Authorization: Bearer ${{ secrets.SERVICE_TOKEN }}"
```

---

## 4. Deployment Configuration

### 4.1 ECS Task Definition (Backend)

```json
{
  "family": "cmb-ecom-backend",
  "cpu": "1024",
  "memory": "2048",
  "networkMode": "awsvpc",
  "requiresCompatibilities": ["FARGATE"],
  "containerDefinitions": [
    {
      "name": "backend",
      "image": "ghcr.io/cmb-ecom/backend:latest",
      "portMappings": [
        {
          "containerPort": 80,
          "protocol": "tcp"
        }
      ],
      "environment": [
        {
          "name": "APP_ENV",
          "value": "production"
        },
        {
          "name": "QUEUE_CONNECTION",
          "value": "redis"
        }
      ],
      "secrets": [
        {
          "name": "DB_PASSWORD",
          "valueFrom": "arn:aws:secretsmanager:region:account:secret:db_password"
        },
        {
          "name": "TIKTOK_APP_SECRET",
          "valueFrom": "arn:aws:secretsmanager:region:account:secret:tiktok_secret"
        }
      ],
      "logConfiguration": {
        "logDriver": "awslogs",
        "options": {
          "awslogs-group": "/ecs/cmb-ecom",
          "awslogs-region": "ap-southeast-1",
          "awslogs-stream-prefix": "backend"
        }
      }
    }
  ]
}
```

### 4.2 ECS Service Configuration

```yaml
# Task Auto Scaling
AutoScalingTarget:
  MinCapacity: 2
  MaxCapacity: 10
  ResourceType: task-definition

ScalingPolicy:
  - Type: TargetTrackingScaling
    TargetValue: 70
    ScaleInCooldown: 300
    ScaleOutCooldown: 60
    MetricType: CPUUtilization

  - Type: TargetTrackingScaling
    TargetValue: 10000
    ScaleInCooldown: 300
    ScaleOutCooldown: 60
    MetricType: RequestCountPerTarget
```

---

## 5. Monitoring & Alerting

### 5.1 CloudWatch Alarms

```yaml
# High Error Rate
Alarm:
  MetricName: 5XXErrorCount
  Threshold: 10
  Period: 300
  EvaluationPeriods: 2
  AlarmActions:
    - arn:aws:sns:region:account:prod-alerts

# High Latency
Alarm:
  MetricName: TargetResponseTime
  Threshold: 2.0
  Period: 60
  EvaluationPeriods: 3

# Queue Depth
Alarm:
  MetricName: ApproximateNumberOfMessagesVisible
  Threshold: 1000
  Period: 300
  EvaluationPeriods: 2
```

### 5.2 Health Check Endpoints

| Endpoint | Check | Interval |
|----------|-------|----------|
| `/health` | Database, Redis | 30s |
| `/ready` | All dependencies | 15s |

---

## 6. Rollback Strategy

### 6.1 Automatic Rollback

```bash
# Check deployment status
aws ecs describe-services \
  --cluster cmb-ecom-production \
  --services backend-api

# If unhealthy, rollback
aws ecs update-service \
  --cluster cmb-ecom-production \
  --service backend-api \
  --task-definition cmb-ecom-backend:previous_version
```

### 6.2 Database Migration Strategy

```php
// For destructive migrations:
// 1. Add new column/table
// 2. Deploy code that uses both old and new
// 3. Backfill data
// 4. Remove old column/table in next deploy
```

---

## 7. Environment Variables

### 7.1 Required Secrets

| Secret | Description | Manager |
|--------|-------------|---------|
| `DB_PASSWORD` | PostgreSQL password | AWS Secrets Manager |
| `TIKTOK_APP_SECRET` | TikTok API secret | AWS Secrets Manager |
| `JWT_SECRET` | JWT signing key | AWS Secrets Manager |
| `AWS_ACCESS_KEY_ID` | AWS credentials | GitHub Secrets |
| `AWS_SECRET_ACCESS_KEY` | AWS credentials | GitHub Secrets |
| `SLACK_WEBHOOK_URL` | Slack notifications | GitHub Secrets |

---

## 8. Release Process

### 8.1 Version Strategy

```
Format: vYYYY.MM.DD-HHMM

Example: v2026.05.07-1430
```

### 8.2 Release Flow

```
1. Create release branch: release/v2026.05.07
2. Update version files
3. Run full test suite
4. Create GitHub Release
5. Tag: git tag v2026.05.07
6. Push: git push origin main --tags
7. CI/CD triggers deployment
```

---

## 9. Order Workflow Pipeline

### 9.1 Order Status Flow

```
┌─────────────────────────────────────────────────────────────────────────────┐
│                        LUỒNG XỬ LÝ ĐƠN HÀNG                                │
└─────────────────────────────────────────────────────────────────────────────┘

┌─────────────┐     ┌─────────────┐     ┌─────────────┐     ┌─────────────┐
│   PENDING   │────▶│  CONFIRMED  │────▶│ PROCESSING  │────▶│AWAITING_    │
│  Chờ xử lý │     │Đã xác nhận │     │Chuẩn bị hàng│     │   PRINT     │
└─────────────┘     └─────────────┘     └─────────────┘     │  Chờ in     │
                                                            └──────┬──────┘
                                                                   │
         ┌────────────────────────────────────────────────────────┘
         │
         ▼
┌─────────────────┐     ┌─────────────┐     ┌─────────────┐     ┌─────────────┐
│  READY_TO_SHIP   │────▶│ PICKING_UP  │────▶│   SHIPPED   │────▶│ IN_TRANSIT  │
│ Sẵn sàng giao   │     │Chờ lấy hàng│     │Đã giao ĐVVC │     │Đang vận chuyển│
└─────────────────┘     └─────────────┘     └─────────────┘     └──────┬──────┘
                                                                           │
         ┌────────────────────────────────────────────────────────────────┘
         │
         ▼
┌─────────────────┐     ┌─────────────┐
│    DELIVERED    │     │   FAILED_   │
│  Đã giao hàng   │     │   DELIVERY  │
└─────────────────┘     │ Giao thất bại│
                        └─────────────┘
```

### 9.2 Workflow API Endpoints

| Method | Endpoint | Description |
|--------|----------|-------------|
| GET | `/orders/{id}/workflow` | Chi tiết workflow |
| POST | `/orders/{id}/workflow/confirm` | Xác nhận đơn |
| POST | `/orders/{id}/workflow/prepare` | Bắt đầu chuẩn bị |
| POST | `/orders/{id}/workflow/ready-to-print` | Đánh dấu sẵn sàng in |
| POST | `/orders/{id}/workflow/print` | In đơn |
| POST | `/orders/{id}/workflow/handover` | Giao cho ĐVVC (quét) |
| POST | `/orders/{id}/workflow/confirm-pickup` | Xác nhận ĐVVC lấy |
| POST | `/orders/{id}/workflow/in-transit` | Đang vận chuyển |
| POST | `/orders/{id}/workflow/delivered` | Đã giao |
| POST | `/orders/{id}/workflow/delivery-failed` | Giao thất bại |

### 9.3 Bulk Workflow Actions

| Method | Endpoint | Description |
|--------|----------|-------------|
| POST | `/orders/workflow/bulk-ready-to-print` | Bulk đánh dấu sẵn sàng in |
| POST | `/orders/workflow/bulk-print` | Bulk in đơn |

---

## 10. Product Mapping Pipeline

### 10.1 SKU Mapping Flow

```
┌─────────────┐     ┌─────────────┐     ┌─────────────┐
│   SYNC      │────▶│   MATCH    │────▶│   REVIEW    │
│Đồng bộ sản  │     │Ghép nối tự │     │Duyệt ghép   │
│phẩm từ sàn  │     │động        │     │nối          │
└─────────────┘     └─────────────┘     └──────┬──────┘
                           │                    │
                           ▼                    ▼
                    ┌─────────────┐     ┌─────────────┐
                    │  MATCHED    │     │UNMATCHED   │
                    │Đã ghép nối  │     │Chưa ghép nối│
                    └─────────────┘     └─────────────┘
```

### 10.2 Product Mapping API Endpoints

| Method | Endpoint | Description |
|--------|----------|-------------|
| GET | `/product-mappings` | Danh sách mappings |
| POST | `/product-mappings` | Tạo mapping |
| PUT | `/product-mappings/{id}` | Cập nhật |
| DELETE | `/product-mappings/{id}` | Xóa |
| POST | `/product-mappings/auto-match` | Ghép nối tự động |
| GET | `/product-mappings/unmapped` | Sản phẩm chưa map |
| GET | `/product-mappings/stats` | Thống kê |
| POST | `/product-mappings/{id}/sync-stock` | Đồng bộ stock |
| POST | `/product-mappings/{id}/sync-price` | Đồng bộ giá |

### 10.3 Supported Platforms

- TikTok Shop
- Shopee
- Lazada
- Amazon
- Tiki

---

**Document Version:** 1.1.0
**Last Updated:** 2026-05-07
