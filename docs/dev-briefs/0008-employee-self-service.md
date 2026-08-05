# Dev Brief 0008：員工自助提出調班／臨時公休

## 背景

`docs/dev-briefs/0007-my-schedule-calendar.md` 才剛把 `/my-schedule` 改成「只有管理職看得到全員班表，正職／兼職只看自己的」。現在發現這條規則擋住了另一個需求：正職／兼職需要能自助提出**調班**（`POST /shift-swaps`，已存在且測試覆蓋，但 `mode=swap` 需要指定「對方那筆具體班次」）與**臨時公休**（`POST /day-offs/ad-hoc`，已存在且測試覆蓋）——但員工如果看不到同事的班表，根本選不出要跟誰換、換哪一筆。

Emperor 裁示：**`/my-schedule` 改回不分身份都能看到全體已發布班表**，用戶自己的名字／班次要高亮顯示以便辨識。本文件**再次取代** `0007` brief 裡「只有管理職看全部人班表」這條規則（`0007` 的 Ambiguities 第 1 項），改回「不分身份都看得到全部」——等於回到 Phase 3 之前更早的假設，但這次是刻意的、記錄在案的決定，不是遺漏。`0007` brief 其餘規則（草稿不可見、行事曆呈現形式、自己班次視覺區別、月份切換）維持不變，這些不受本次異動影響。

同時本次新增兩個員工自助提出頁面（或就近嵌入 `/my-schedule`）：調班申請、臨時公休申請。

## Scope

1. **`GET /my-schedule` 行為還原**：拿掉 `0007` 加的 `employee_type === 'manager'` 條件判斷，回到不分身份都回傳整月所有已發布班次（含 `employee_name`）。管理職與一般員工看到的資料完全一致，差別依然只在管理職多一個「前往班表管理」連結。
2. **調班申請表單**：嵌入 `/my-schedule` 頁面（不開新頁），讓員工能：
   - 選自己的一筆已發布班次作為 `source_shift_id`（來源：當月 `shifts` 資料裡 `employee_id` 等於自己的那些）。
   - 選模式：`reassign`（換到別的日期/班次，自己決定新日期＋新班次）或 `swap`（跟某位同事的某筆班次對調，需選 `target_shift_id`）。
   - `swap` 模式的候選清單，直接從 `/my-schedule` 已經拿到的整月 `shifts` 資料裡篩出「不是自己的」那些即可，不需要新的後端查詢。
   - 送出打既有的 `POST /shift-swaps`，顯示既有的 validation errors（例如「該班次已有待審核調班」「調班目標日期必須在原班表月份內」等，比照 `tests/Feature/ShiftSwapRequestTest.php` 已鎖定的訊息）。
3. **臨時公休申請表單**：同樣嵌入 `/my-schedule`，欄位只有日期（`>= today`），送出打既有的 `POST /day-offs/ad-hoc`，顯示既有 validation errors。

不做：新的後端路由（`POST /shift-swaps`、`POST /day-offs/ad-hoc` 都已存在且已測試，本次純粹補前端）；員工查看自己過去提出的調班／公休申請歷史或審核狀態（目前沒有對應的 GET 路由，需要的話留待下一輪另外評估）；固定公休（`POST /day-offs/recurring`）的前端——本次只處理「臨時」調班與公休，固定公休 UI 不在本次範圍；管理職審核流程（`PendingReviews.vue` 已經在 Phase C 做過，不動）。

## Authoritative Terms

沿用 `CONTEXT.md`：`調班（Shift Swap）`、`臨時公休（Ad-hoc Day Off）`。避免使用 glossary 列出的替代詞（「換班」「請假」「排班異動」等）——本文件標題用「請假」只是方便 Emperor 溝通，實作與畫面文字一律用「臨時公休」。

## Testing Seam

唯一測試 seam：Laravel Feature Test（HTTP 層），延續全專案慣例。

前端表單本身無自動化測試（延續既有前端 TDD 例外慣例），改用手動瀏覽器驗證。

## Route List

### `GET /my-schedule`（既有路由，行為還原）

**變更**：移除 `0007` 加入的 `->when($request->user()->employee_type !== 'manager', ...)` 條件，改回不分身份都回傳整月所有已發布班次。

Feature Test 斷言（修改既有測試）：

- `0007` 新增的 `test_manager_my_schedule_shows_all_employees_shifts` 保留，語意不變（管理職看全部，本來就符合新規則）。
- `0007` 沿用自 Phase 3 的 `test_my_schedule_hides_draft_and_shows_published_own_shifts_only`：**這次需要改寫**，把「一般員工只看到自己」的斷言改成「一般員工也看得到全部員工的已發布班次」，比照管理職的測試寫法。這是本次刻意要推翻的部分，不是誤改。
- `test_manager_my_schedule_reflects_live_team_state_after_shift_add_and_remove`（`0007` 新增）：改成不分身份驗證，或直接確認一般員工視角也能看到全體最新狀態。
- 草稿班表班次不可見，不分身份——這條規則不變，必須繼續維持綠燈。

### `POST /shift-swaps`、`POST /day-offs/ad-hoc`（既有路由，不變）

不改後端行為，僅供前端串接。既有 Feature Test（`tests/Feature/ShiftSwapRequestTest.php`、`tests/Feature/AdHocDayOffRequestTest.php`）維持不動、必須全數維持綠燈。

## Frontend：`/my-schedule` 新增兩個表單區塊

檔案：`resources/js/Pages/MySchedule.vue`（在既有行事曆下方新增，不建立新頁面/新路由）。

### 調班申請

- 表單：
  - 「我的班次」下拉：從 `shifts` 中篩出 `employee_id === 目前登入者 id` 的項目，選項顯示日期＋班次（例如「2026-08-15 早班」）。
  - 模式切換：`reassign` / `swap`（單選按鈕或下拉，worker 自行決定 UI 元件）。
  - `reassign` 模式：顯示日期（`type="date"`）＋班次（早班/晚班）輸入。
  - `swap` 模式：顯示「對方班次」下拉，從 `shifts` 中篩出「不是自己的」項目，選項顯示員工姓名＋日期＋班次（例如「王小明・2026-08-16 晚班」）。
  - 送出打 `POST /shift-swaps`，對應欄位：`mode`、`source_shift_id`、`target_shift_id`（swap）或 `target_date`+`target_slot`（reassign）。
  - 顯示 `form.errors.*`，成功後 `form.reset()`。
- 因為既有規則是「同一來源班次同時只能有一筆待審核調班」，送出成功後不需要特別處理，讓使用者自然透過錯誤訊息得知（沿用既有 `該班次已有待審核調班。` 訊息）。

### 臨時公休申請

- 表單：單一日期欄位（`type="date"`，`min` 設為今天，呼應後端 `after_or_equal:today`），送出打 `POST /day-offs/ad-hoc`。
- 顯示 `form.errors.*`（例如「已有待審核或已核准的臨時公休。」），成功後 `form.reset()`。

### 共用

- 樣式沿用既有頁面慣例（Tailwind、`bg-zinc-50`/`border-zinc-200`/`text-zinc-950`、既有表單欄位＋錯誤訊息排版）。
- 不加新的 npm 依賴、不加新 UI 元件庫。
- 兩個表單管理職也看得到（`/my-schedule` 不分身份共用同一頁），管理職一樣可以對自己的班次提出調班／臨時公休申請——這不是新規則，後端 `POST /shift-swaps`、`POST /day-offs/ad-hoc` 本來就沒有排除管理職。

## TDD Slice Plan

每一步都先寫一個 Feature Test 看它 RED，再用最小實作讓它 GREEN。

1. `GET /my-schedule`：一般員工改回看得到全體已發布班次（**改寫**既有測試，這是本次刻意推翻 `0007` 限制的核心變更）。
2. `GET /my-schedule`：草稿班表班次依然不可見，不分身份（確認沒有連帶改壞）。
3. 確認 `tests/Feature/ShiftSwapRequestTest.php`、`tests/Feature/AdHocDayOffRequestTest.php` 全數維持綠燈（不用新增後端測試，純前端串接既有已測試路由）。

前端手動驗證（見下方 Manual verification）取代自動化測試。

## Acceptance Checklist

- `GET /my-schedule` 不分身份回傳整月所有已發布班次，每筆帶 `employee_name`。
- 自己的班次在行事曆上維持高亮（`0007` 已做，本次不變）。
- `/my-schedule` 新增調班申請與臨時公休申請兩個表單，皆可正常送出並顯示既有後端的 validation 錯誤訊息。
- `swap` 模式的對方班次候選清單直接來自 `/my-schedule` 既有的 `shifts` prop，沒有新增後端查詢。
- 沒有新增後端路由，`POST /shift-swaps`、`POST /day-offs/ad-hoc` 既有測試全數維持綠燈。
- 沒有引入新的 npm 依賴。

## Ambiguities — Resolved by Emperor（2026-08-05）

1. **`/my-schedule` 的可見範圍**：**不分身份都能看到全體已發布班次**，自己的部分要高亮。此舉明確取代 `0007` brief 的「只有管理職看全部」規則——這是本次會話內第二次調整這條規則，特此記錄清楚：Phase 3 原始規則（只看自己）→ `0007`（管理職看全部、其餘看自己）→ `0008`（本文件，不分身份都看全部）。以本文件為最終版本。
2. **調班/臨時公休申請頁面的位置**：**嵌入 `/my-schedule`**，不開新路由/新頁面，因為員工瀏覽班表與提出申請本來就是同一個情境動作。

## Ambiguities — Left to Worker

1. **`swap`/`reassign` 模式切換的 UI 元件**（單選按鈕、Tab、下拉）：worker 自行決定，不影響驗收。
2. **表單在頁面上的排列順序**（調班在前或臨時公休在前，相對於行事曆的上下位置）：worker 自行決定，不影響驗收。
3. **是否要在候選清單裡排除「已經有待審核調班的來源班次」**：不需要，後端本來就會在送出時擋下並回傳錯誤，前端不需要預先過濾，維持最小實作。
