# Dev Brief 0006：管理職後台介面

## 背景

Phase 1-5 全部依「唯一測試 seam：Laravel Feature Test（HTTP 層）」的慣例開發，前端只做最小 Inertia render 佔位，從未真正做出可操作的畫面。登入表單補完後（`docs/dev-briefs/0001-phase1-login.md`）用瀏覽器實際跑一次登入才發現：管理職登入後被導到 `/my-schedule`（員工個人班表頁），**完全沒有任何連結能到管理功能**；就算手動打 URL 到 `/schedules/{month}`，那頁也只是唯讀表格，沒有任何表單或按鈕。

盤點後端已完成、但前端完全沒有介面的管理職功能：

| 功能 | 既有路由 | 目前前端 |
|---|---|---|
| 排班（指派/移除班次） | `POST/DELETE /schedules/{month}/shifts` | 無 |
| 發布班表 | `POST /schedules/{month}/publish` | 無 |
| 匯出班表 | `GET /schedules/{month}/export` | 無 |
| 自動排班建議 | `POST /schedules/{month}/auto-suggest` | 無 |
| 臨時公休審核 | `POST /day-offs/ad-hoc/{id}/approve,reject` | 無（甚至**沒有列表路由**看有哪些待審） |
| 調班審核 | `POST /shift-swaps/{id}/approve,reject` | 無（甚至**沒有列表路由**看有哪些待審） |
| 排班衝突設定 | `POST/DELETE /conflict-pairs` | 無（甚至**沒有列表路由**看目前設了哪些） |
| 員工帳號建立 | `POST /employees` | 無（甚至**沒有列表路由**看目前有哪些員工） |

後三項不只是缺前端，連「列出目前資料」的 GET 路由都不存在——審核者/管理職沒有任何管道知道有什麼在等審核。這份 brief 把整套管理職後台規劃出來，分 5 個獨立 phase，每個都可以單獨過一輪 `/ccb-dev`（開發 → 驗證 → review），不要求一次做完。

## 整體 Scope

對應 User Stories 1, 4, 5, 6, 11, 14, 16, 17, 18, 19-22, 24, 26, 27（皆為既有後端行為，本次只補前端與必要的最小後端補強）。

**共用基礎設施**（所有 phase 都依賴，須最先做）：

1. **管理職導覽入口**：任何頁面只要目前登入者是管理職，就要能看到連到 `/schedules/{目前月份}` 的連結。判斷方式直接用 Inertia 既有的 shared prop `$page.props.auth.employee.employee_type`（見 `app/Http/Middleware/HandleInertiaRequests.php`，已經有 `auth.employee` 全域共享，不需要新增後端 prop），不需要每個 route 各自傳。
2. **Flash 訊息橋接**：目前 `warning`（`ScheduleShiftTest`、`ShiftSwapRequestTest` 已測試覆蓋）與 `auto_schedule_summary`（`AutoScheduleSuggestionTest` 已覆蓋）都只寫進 Laravel session，**沒有橋接進 Inertia 的 shared props**，前端目前完全讀不到。`HandleInertiaRequests::share()` 需要新增：
   ```php
   'flash' => [
       'warning' => fn () => $request->session()->get('warning'),
       'auto_schedule_summary' => fn () => $request->session()->get('auto_schedule_summary'),
   ],
   ```
   這是本 brief唯一涉及既有共用中介層的後端改動，影響所有頁面，需補 Feature Test：任何既有會寫入 `warning`/`auto_schedule_summary` 的 request，改用 `assertInertia()` 斷言 `page.props.flash.warning`／`page.props.flash.auto_schedule_summary` 而非只斷言 session（原本斷言不用刪，用`assertSessionHas`的舊測試繼續留著鎖 session 行為，新增等價的 `assertInertia` 斷言鎖 Inertia 橋接行為）。

**不做**（每個 phase 也會各自重申）：新 UI 元件庫、新前端測試工具（Vitest/Jest/Playwright test）、樣式重新設計、RWD/手機版優化、即時更新（WebSocket/polling）、多語系。全部沿用 `MySchedule.vue`/`Schedule.vue`/`Login.vue` 現有的 Tailwind + 純 Vue 3 `<script setup>` + Inertia `useForm` 寫法。

## Testing Seam（延續 + 補充）

- 後端新增/變更的行為（新 GET 列表路由、`HandleInertiaRequests` 的 flash 橋接）：走既有慣例，Laravel Feature Test，TDD RED→GREEN，用 `assertInertia()` 斷言 props 內容。
- 前端 Vue 頁面/表單本身：延續 `0001-phase1-login.md` 定下的**TDD 例外**——本專案沒有前端測試工具，且表單呼叫的後端路由已有 Feature Test 覆蓋。每個 phase 完成後改用**手動瀏覽器驗證**（截圖或明確描述操作結果），不補前端自動化測試。
- 每個 phase 收工前都要重跑一次全套 `php artisan test`，確認新增的後端列表路由測試通過、且沒有把既有測試改壞。

## Phase A：管理職導覽 + 排班後台核心

**目的**：直接回應「管理職登入後應該要有對應功能顯示」——這是最小可行的修復。

### 後端補強

1. `HandleInertiaRequests::share()` 加上「共用基礎設施」第 2 點的 `flash` 橋接。
2. `GET /schedules/{month}` 現有 Inertia props 加一個 `employees` 陣列（`id`、`name`、`employee_type`），供指派班次表單的下拉選單使用。這是既有 route 的 additive 變更，不影響既有測試斷言的欄位，只是多一個 key。需補 Feature Test：`assertInertia` 斷言 `employees` 陣列存在且包含建立的員工。

### 前端

- `MySchedule.vue`：管理職登入時，在頁面上方顯示一個連到 `/schedules/{本月 YYYY-MM}` 的連結/按鈕（例如「前往班表管理」），非管理職不顯示。
- `Schedule.vue` 從唯讀表格升級為可操作頁面：
  - **指派班次表單**：日期（`type="date"`，限制在該月）、班次下拉（早班/晚班）、員工下拉（用新增的 `employees` prop），送出打 `POST /schedules/{month}/shifts`，顯示 validation errors（`form.errors`）與 `flash.warning`（例如兼職整天班、公休命中、排班衝突的軟性提醒）。
  - **移除班次**：既有表格每列加一個「移除」按鈕，打 `DELETE /schedules/{month}/shifts/{shift}`。
  - **發布**：按鈕打 `POST /schedules/{month}/publish`；`schedule.status === 'published'` 時按鈕顯示為已發布狀態（可以是 disabled 或改文字，不必阻擋重複點擊，因為後端本身冪等）。
  - **匯出連結**：`<a :href="\`/schedules/${month}/export\`">`，只在 `schedule.status === 'published'` 時顯示（草稿匯出後端會 404，前端不必特別擋，但不顯示連結給使用者踩雷是基本禮貌）。
  - **月份切換**：上一月/下一月連結（純粹改 `{month}` path，不需要額外後端支援）。

### Acceptance

- 管理職登入 → 看到「前往班表管理」連結 → 進入 `/schedules/{month}` → 能實際指派班次、移除班次、發布、匯出、切換月份。
- 非管理職（`/my-schedule`）看不到管理連結。
- 既有 `tests/Feature/ScheduleShiftTest.php`、`ScheduleExportTest.php` 全數維持綠燈。

## Phase B：自動排班建議觸發

**依賴**：Phase A（`Schedule.vue` 已可操作）。

### 前端

- `Schedule.vue` 新增一個「自動排班建議」表單區塊：`minimum_headcount`（number input）、`minimum_headcount_weight`／`fair_distribution_weight`（number input 或 slider，取決於 worker 判斷何者更快做出來，不強制），送出打 `POST /schedules/{month}/auto-suggest`。
- 送出後用「共用基礎設施」新增的 `flash.auto_schedule_summary` 顯示結果摘要：`created_shift_count`、`shortfalls` 列表（date/slot/assigned/minimum_headcount）。
- 若目標月份已 `published`，後端 validation fail，前端顯示對應錯誤訊息（`form.errors.schedule`）。

### Acceptance

- 管理職在 draft 月份送出表單後，畫面看得到新增了幾筆班次、有哪些 date+slot 未達最低出勤人數。
- 對 published 月份送出時看得到清楚的錯誤訊息，不是空白或卡住。

## Phase C：臨時公休 + 調班審核佇列

**問題**：`POST /day-offs/ad-hoc/{id}/approve|reject`、`POST /shift-swaps/{id}/approve|reject` 都已存在，但**沒有任何 GET 路由列出待審項目**——管理職連 `{id}` 是多少都不知道。

### 後端新增

1. `GET /day-offs/ad-hoc`：角色管理職。回傳目前 `status=pending` 的臨時公休申請列表（含 `id`、`employee_id`、員工姓名、`date`）。需補 Feature Test：未登入導向 `/login`、非管理職 403、管理職可看到 pending 列表、已審核（approved/rejected）不出現在列表。
2. `GET /shift-swaps`：角色管理職。回傳目前 `status=pending` 的調班申請列表（含 `id`、`mode`、申請人姓名、來源班次 date/slot、目標班次或目標 date/slot）。需補 Feature Test，斷言同上模式。

### 前端

- 新頁面 `PendingReviews.vue`（或併入 `Schedule.vue` 側欄，worker 依可讀性判斷，不強制拆頁）：
  - 臨時公休列表，每列有「核准」「拒絕」按鈕，各打對應既有 approve/reject 路由。
  - 調班列表，同樣每列「核准」「拒絕」按鈕。
  - 操作後列表即時反映（Inertia 預設 reload 當頁 props 即可，不需要額外狀態管理）。
- 從 Phase A 的導覽入口可以連到這個新頁面（或錨點）。

### Acceptance

- 管理職能在畫面上看到所有待審的臨時公休與調班申請，點按鈕就能核准/拒絕，操作後項目從列表消失。

## Phase D：排班衝突設定

**問題**：`POST /conflict-pairs`、`DELETE /conflict-pairs/{id}` 已存在，**沒有 GET 列表路由**。

### 後端新增

`GET /conflict-pairs`：角色管理職。回傳目前所有 `ConflictPair`（含雙方員工姓名）。需補 Feature Test：未登入/非管理職擋下、管理職可看到列表內容正確。

### 前端

- 新頁面（或併入既有管理頁面）：兩個員工下拉（複用 Phase A 已經有的員工列表來源，或這個路由自己回傳 `employees`，worker 判斷哪個較不重複）建立衝突配對，既有列表每列「刪除」按鈕。

### Acceptance

- 管理職能新增/刪除排班衝突配對，畫面即時反映目前設定。

## Phase E：員工帳號管理

**問題**：`POST /employees` 已存在，**沒有 GET 列表路由**。

### 後端新增

`GET /employees`：角色管理職。回傳所有員工（`id`、`name`、`email`、`employee_type`，不含密碼欄位，`Employee` model 已經有 `#[Hidden(['password', 'remember_token'])]`，序列化時本來就不會外洩）。需補 Feature Test。

### 前端

- 新頁面：建立員工表單（`name`/`email`/`password`/`employee_type` 下拉），既有員工列表。

### Acceptance

- 管理職能在畫面上建立新員工帳號並看到目前所有員工列表。

## 建議執行順序

Phase A → B → C → D → E，理由：A 是這次問題的最小修復、直接可用；B 是 A 的自然延伸（同一頁面）；C/D/E 各自獨立、優先度可依 Emperor 需求調整順序，彼此沒有依賴關係（除了都依賴 Phase A 的導覽入口才「找得到」）。

**每個 phase 建議各自跑一輪 `/ccb-dev`**（開發 → main 驗證 → review），不要一次把 5 個 phase 塞進同一個 worker job——診斷過 Phase 1 補記的經驗，範圍愈聚焦，TDD 證據與 review 才對得準。

## Ambiguities — Left to Worker

1. **PendingReviews 是獨立頁面還是併入 Schedule.vue**：worker 依畫面複雜度與可讀性判斷，兩者對外行為（管理職看得到、能操作）沒有差異，不需要請示。
2. **員工/衝突配對下拉選單的資料來源**：若 Phase D/E 各自新增列表路由已經回傳員工資料，Phase A 的 `employees` prop 可能重複；worker 判斷是否共用同一份或各自回傳，不影響外部行為。
3. **自動排班建議的權重輸入用 number input 還是 slider**：不影響驗收，worker 自行決定。
4. **月份切換的 UI 形式**（純文字連結 vs 按鈕）：不影響驗收。

## Ambiguities — 需 Emperor 裁示

無。這份 brief 涵蓋的都是既有後端行為補前端，沒有新的業務規則需要決定；若 worker 開發過程中發現後端規則本身有沒討論過的情境，屬於新的需求問題，屆時再個別提出。
