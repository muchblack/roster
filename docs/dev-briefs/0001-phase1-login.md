# Phase 1 Dev Brief（補記）：登入與登出

## 補記說明

本文件為**追溯記錄（retroactive）**，非事前規劃。Phase 1（`381ed11 feat: add employee login`、`7ed266b test: require my schedule placeholder`）當時未產出 dev-brief 就直接實作，導致 `docs/dev-briefs/` 編號從 0002 開始、缺少 0001。本文件補上：

1. 把 Phase 1 已經上線的登入行為（`GET /login`、`POST /login`）追溯記錄成正式文件，格式對齊 Phase 2-5 慣例，方便日後查找。
2. 盤點後發現的缺口一併規劃為待實作項目：**完全沒有 `logout` 路由**，且登入測試只有 1 支 happy path（`tests/Feature/LoginTest.php`），沒有密碼錯誤、沒有登出相關測試。
3. 後端補完並經 CCB 全流程驗證通過後，在瀏覽器實際操作時才發現 `Login.vue` **完全沒有表單**——這是全站通例，`MySchedule.vue`、`Schedule.vue` 同樣零表單、零互動，因為 Testing Seam 一直只鎖定 HTTP 層，前端從未真的做出來。Emperor 已裁示把登入表單納入本次補記範圍，交 worker1 開發（詳見下方「Frontend: 登入表單」章節）。

## Scope

對應 User Stories 2、3：

- 系統不開放員工自行註冊（已透過「沒有 `POST /register` 路由，帳號只能經 `POST /employees` 由管理職建立」滿足，本階段不新增註冊相關行為）。
- 任何員工類別（管理職／正職／兼職）皆可用 email + password 登入，登入後導向 `/my-schedule`。
- 密碼錯誤或帳號不存在時，回傳可辨識的驗證錯誤，不洩漏「帳號存在與否」以外的資訊。
- **新增**：已登入員工可登出，登出後 session 失效，原本需要登入的路由重新導向 `/login`。
- **新增**：`Login.vue` 補上可實際操作的登入表單（email + password + 送出按鈕 + 錯誤訊息顯示），讓 `POST /login` 這條已測試覆蓋的路由能被真人透過瀏覽器操作到，不只是 Feature Test 直接呼叫。

不做：忘記密碼／重設密碼（spec 未要求，且帳號只能由管理職建立，重設流程留待有需求時再開新 brief）、登入失敗次數限制／鎖定（MVP 精神下暫不加，理由見 Ambiguities）、記住我（remember me）、多因子驗證、session 逾時時間客製化（沿用 Laravel 預設 session 設定）。前端部分不做：登出按鈕/UI（`POST /logout` 目前只在後端存在，沒有任何頁面呼叫它，屬於下一輪範疇，本次不畫蛇添足）、樣式打磨、loading/disabled 狀態以外的 UX 細節、其他頁面（`MySchedule.vue`、`Schedule.vue`）的表單化——只補登入這一個表單。

## Authoritative Terms

`CONTEXT.md` 目前沒有「登入」「登出」詞條——這是跨 phase 的基礎設施行為，不是排班業務詞彙，本階段不新增 Language glossary 詞條，直接沿用既有的 `Employee`、`員工類別（Staff Type）`。

## Testing Seam

唯一測試 seam：Laravel Feature Test（HTTP 層）。

測試必須送出真實 HTTP request，走 route closure -> `auth()->attempt()` / session -> DB。不要 mock 內部 service 或 `Auth` facade。斷言 HTTP response、`assertAuthenticated()` / `assertGuest()`、session 資料。

延續既有慣例：

- route 寫在 `routes/web.php`，用 closure。
- 成功登入後 `redirect('/my-schedule')`（Phase 1 既有行為，本階段沿用）。
- 登入失敗 `back()->withErrors(...)`，走 Laravel session validation errors。
- 登出成功後 `redirect('/login')`。

## Data Model Expectations

不新增資料表。沿用既有 `Employee`（`employees` 表，`password` 欄位已用 `hashed` cast）。登出不需要額外欄位，使用 Laravel 內建 session-based auth（`auth()->logout()` + session invalidate + regenerate token）。

## Route List

### `GET /login`

角色：任何人（已登入或未登入皆可呼叫，Phase 1 既有行為，本階段不變更）。

用途：顯示登入頁。

Feature Test 斷言（既有，不需新增）：

- 未登入呼叫回 `200`，Inertia render `Login`。

### `POST /login`

角色：任何人。

用途：以 email + password 登入。

Request：

```json
{
  "email": "manager@example.com",
  "password": "password"
}
```

Validation：

- `email` required、email。
- `password` required、string。

Feature Test 斷言：

- **既有**：合法帳密登入成功，`assertAuthenticatedAs($employee)`，response redirect 到 `/my-schedule`。
- **新增**：密碼錯誤時登入失敗，`back()->withErrors(['email' => ...])`，`assertGuest()`，不建立 session。
- **新增**：email 不存在時登入失敗，行為與密碼錯誤一致（不得讓呼叫方分辨「密碼錯」與「帳號不存在」），`assertGuest()`。
- **新增**：`email`／`password` 缺漏時 validation fail，`assertGuest()`。
- **新增**：已登入員工再次呼叫 `POST /login`（例如重複送出登入表單）成功以新帳密登入，前一個 session 對應的登入狀態被新登入取代（沿用 Laravel `attempt()` 預設行為，不特別阻擋，測試鎖定這個既定行為，避免日後改壞）。

### `POST /logout`（新增）

角色：任何已登入員工。

用途：登出目前 session。

Validation/Authorization：

- 呼叫者必須登入；未登入呼叫視實作走既有 `auth` middleware 慣例（導向 `/login`）。

Feature Test 斷言：

- 未登入呼叫 `POST /logout` 導向 `/login`（沿用 `auth` middleware 慣例，不特別放行）。
- 已登入員工呼叫 `POST /logout` 後 `assertGuest()`，response redirect 到 `/login`。
- 登出後原本需要登入的路由（例如 `GET /my-schedule`）重新呼叫會導向 `/login`，確認 session 確實失效而非只是回應層面的假象。

## Frontend：登入表單

檔案：`resources/js/Pages/Login.vue`。

目前內容（全部）：

```vue
<template>
    <main class="min-h-screen bg-zinc-50 px-6 py-10 text-zinc-950">
        <section class="mx-auto max-w-md">
            <h1 class="text-2xl font-semibold">Roster</h1>
            <p class="mt-4 text-sm text-zinc-600">請使用管理職建立的員工帳號登入。</p>
        </section>
    </main>
</template>
```

要求：

- 用 `@inertiajs/vue3` 既有的 `useForm`（`import { useForm } from '@inertiajs/vue3'`），不新增任何 npm 依賴（`package.json` 已有 `@inertiajs/vue3`，夠用）。
- 表單欄位：`email`（`type="email"`）、`password`（`type="password"`），送出按鈕文字「登入」。
- 送出時呼叫 `form.post('/login')`，符合既有 `POST /login` 的 request shape（`email`、`password`）。
- 錯誤顯示：`form.errors.email`、`form.errors.password` 各自顯示在對應欄位下方；後端密碼錯誤/帳號不存在都是 `email` key，所以「帳密不正確」訊息會自然顯示在 email 欄位下，不需要額外處理。
- 送出中按鈕需 disable（`form.processing`），避免重複點擊觸發多次 request（背後雖有 DB 層防護，但這是前端基本禮貌，不算超出範疇）。
- 樣式沿用既有頁面慣例：Tailwind utility class、`bg-zinc-50`/`text-zinc-950`/`border-zinc-200` 色調，比照 `MySchedule.vue`、`Schedule.vue` 現有寫法（不要引入新的 UI 元件庫）。

## TDD 例外（main 記錄，worker 不需再請示）

此段落沒有 RED/GREEN 可循：本專案 Testing Seam 從 Phase 1 就定義為「唯一測試 seam：Laravel Feature Test（HTTP 層）」，`package.json` 沒有任何前端測試工具（無 Vitest/Jest/Playwright test config），且截至目前**全站沒有第二個表單可以參照既有前端測試慣例**——這是全專案第一個表單。為此新增一整套前端測試基礎設施（Vitest + @vue/test-utils）超出這次「補一個登入表單」的範疇，且沒有 Emperor 額外指示前端測試策略，不擅自決定。

因此：`Login.vue` 的表單本身**不要求**新的自動化測試；`POST /login` 的行為已經被 `tests/Feature/LoginTest.php` 完整覆蓋（表單只是換一個管道呼叫同一支已測試路由，不是新行為）。驗收改用**手動驗證**：worker 完成後用 curl 或瀏覽器截圖證明「輸入帳密送出後導向 `/my-schedule`」與「輸入錯誤密碼後畫面顯示錯誤訊息」兩個情境皆成立，附在完成回報中即可。

若日後這個專案要正式導入前端測試，屬於獨立的基礎設施決策，應該另開 brief 讓 Emperor 裁示，不要在這裡順手夾帶。

## TDD Slice Plan

每一步都先寫一個 Feature Test 看它 RED，再用最小實作讓它 GREEN。1-2 為既有行為的回歸測試（目前已 GREEN，本階段只是把它們的規格寫進文件），3 起為新增缺口。

1. `POST /login`：合法帳密登入成功並導向 `/my-schedule`（既有，`tests/Feature/LoginTest.php` 已覆蓋）。
2. `POST /login`：密碼錯誤時登入失敗且維持未登入狀態。
3. `POST /login`：email 不存在時登入失敗，行為與密碼錯誤一致。
4. `POST /login`：缺 `email` 或 `password` validation fail。
5. `POST /logout`：未登入呼叫導向 `/login`。
6. `POST /logout`：已登入員工可登出，`assertGuest()`，response 導向 `/login`。
7. `POST /logout`：登出後原本需要登入的路由（`GET /my-schedule`）重新導向 `/login`，確認 session 已失效。

## Acceptance Checklist

- 所有新測試都是 HTTP Feature Test。
- 沒有 mock 內部 service/`Auth` facade。
- 只新增登出行為與登入的缺漏測試；不新增註冊、忘記密碼、登入鎖定、多因子驗證。
- 密碼錯誤與帳號不存在的登入失敗行為一致，不洩漏帳號是否存在。
- 登出後 session 確實失效，不是只回應 redirect 但 session 仍有效。
- 現有 `tests/Feature/LoginTest.php` 全數維持綠燈，不因本階段變更被改壞。
- `Login.vue` 有可實際操作的 email/password 表單，送出後打 `POST /login`。
- 合法帳密送出後，瀏覽器實際導向 `/my-schedule`（手動驗證，非 Feature Test）。
- 錯誤帳密送出後，畫面顯示錯誤訊息，不是空白或 500（手動驗證，非 Feature Test）。
- 沒有新增前端測試依賴（Vitest/Jest/Playwright 等），沒有新增登出 UI，沒有動到 `MySchedule.vue`/`Schedule.vue`。

## Ambiguities — Left to Worker

若 Emperor 未另行裁示，下列可作為實作預設：

1. **登入失敗次數限制／鎖定**：本階段**不加**。理由：spec 與既有 5 個 phase 都沒有提過任何暴力破解防護需求，帳號只能由管理職建立、使用者數量少（單一店面內部系統），加鎖定機制屬於超出目前規格的預防性設計；若日後有需求，屬於獨立安全強化項目，屆時再開新 brief 評估（例如用 Laravel 內建 `RateLimiter`，不需新依賴）。
2. **`POST /logout` 是否接受 `GET`**：只做 `POST`，比照 Laravel/Laravel Breeze 慣例避免 CSRF-less logout 被連結誤觸發。
3. **登出後導向頁面**：導向 `/login`（比照登入頁本身既有的 `name('login')` route），不導向 `/`（`/` 目前也是渲染 `Login` 頁，兩者行為上一致，選 `/login` 是因為語意更明確）。
4. **Response 慣例**：跟隨既有專案慣例（Inertia redirect + session validation errors），與 Phase 1-5 保持一致，不需另外請示。
