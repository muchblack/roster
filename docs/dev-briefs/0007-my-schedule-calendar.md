# Dev Brief 0007：我的班表改為行事曆檢視（管理職可見全員）

## 背景

Phase 3（`docs/dev-briefs/0003-phase3-shift-publish.md`）當初把 `/my-schedule` 設計成「只顯示自己的已發布班次」，並在 Acceptance Checklist 明訂「員工看不到其他員工的 Shift」，管理職查看時也刻意驗證「不是管理職總覽」（`test_manager_my_schedule_is_not_admin_overview`）。

Emperor 現在裁示：**只有管理職查看 `/my-schedule` 時能看到全體員工的已發布班表；正職／兼職員工維持 Phase 3 原本規則，只看得到自己的班次**。呈現形式改為行事曆（月曆），**不分身份都套用同一種呈現方式**——差別只在資料範圍（管理職看全部、一般員工看自己），不是呈現手法不同。唯讀即可，編輯仍然只能在管理職專用的 `/schedules/{month}` 進行，那頁本次不動。

本文件**只取代** Phase 3 brief 裡「管理職 my-schedule 不是總覽」這一條規則（`test_manager_my_schedule_is_not_admin_overview` 的假設本次被推翻）。「員工看不到其他員工的 Shift」這條規則**對一般員工繼續有效，不推翻**——只是新增管理職的例外。其餘 Phase 3 規則（草稿不可見、只顯示 published、月份 query 參數等）維持不變。

## Scope

- `GET /my-schedule` 依查看者身份決定資料範圍：**管理職**回傳目標月份**所有**員工的已發布班次（含每筆班次所屬員工姓名）；**正職／兼職**維持 Phase 3 既有規則，只回傳自己的已發布班次。
- 草稿班表的班次依然不可見，這條規則不分身份、不變。
- 前端 `MySchedule.vue` 從目前的清單（flat list）改成**月曆網格**呈現，管理職與一般員工共用同一套呈現元件：每一天一格，格內分早班／晚班兩列，列出該時段的員工姓名——一般員工的資料本來就只有自己，所以格子自然只會顯示自己的班次；管理職因為拿到全體資料，格子會顯示所有人。
- 目前登入者自己的班次，在行事曆上要有明顯的視覺區別（例如底色、粗體）——這對管理職尤其重要（要在全體資料中認出自己的班），對一般員工則是錦上添花（反正整份資料都是自己的）。
- 月份切換（上一月/下一月），比照 `Schedule.vue` 既有的月份運算方式（原生 `Date`，不引入套件）。
- 管理職查看 `/my-schedule` 時的導覽連結（「前往班表管理」）維持不變，仍然連到 `/schedules/{month}` 供編輯使用。

不做：`/my-schedule` 本身加任何編輯功能（指派/移除班次）——編輯維持管理職專屬、只能在 `/schedules/{month}` 做；不改 `Schedule.vue`（管理職後台頁面）的呈現方式，那頁繼續用表格，本次只改 `/my-schedule`；不加行事曆套件（FullCalendar 等），用純 CSS Grid + 原生 JS 日期運算。

## Authoritative Terms

沿用 `CONTEXT.md` 既有詞彙：`班次（Shift）`、`員工類別（Staff Type）`、`班表狀態（Schedule Status）`、`班表週期（Schedule Cycle）`。本階段不新增詞彙——「行事曆」只是本頁面的呈現手法，不是新的業務概念，不需要寫進 Language glossary。

## Testing Seam

唯一測試 seam：Laravel Feature Test（HTTP 層），延續全專案慣例，用 `assertInertia()` 斷言 props。

前端行事曆本身的排版/分組邏輯無自動化測試（延續 `0001-phase1-login.md` 建立的前端 TDD 例外慣例：專案無前端測試工具，後端資料格式已由 Feature Test 鎖定），改用手動瀏覽器驗證。

## Route List

### `GET /my-schedule`（既有路由，行為變更）

角色：任何已登入員工。

**變更**：依查看者 `employee_type` 決定過濾條件——

- `employee_type === 'manager'`：移除 `where('employee_id', ...)` 過濾，回傳目標月份「該月 published schedule 底下的所有 Shift」。
- 其他身份（`full_time`/`part_time`）：維持既有 `where('employee_id', $request->user()->id)` 過濾，行為與 Phase 3 完全一致。

不分身份，每筆 shift 都額外帶 `employee_name`（透過既有 `employee` 關聯取得，比照 `Schedule.vue` 的 `GET /schedules/{month}` 已經在用的 `employee:id,name,email,employee_type` eager load 手法）——一般員工的清單本來就只有自己一筆，加這個欄位不影響行為，只是讓前端行事曆元件對管理職／一般員工能共用同一套渲染邏輯，不需要另外判斷「有沒有 employee_name」。

Response shape（在既有欄位基礎上新增 `employee_name`）：

```json
{
  "message": null,
  "month": "2026-08",
  "shifts": [
    { "id": 1, "employee_id": 3, "employee_name": "王小明", "date": "2026-08-15", "slot": "morning" }
  ]
}
```

`message` 語意：管理職查看時是「這個月全店沒有任何已發布班次」；一般員工查看時維持 Phase 3 原意「我這個月沒有班次」。兩者共用同一個 `尚無已發布班表` 文案，語意上的差異不需要前端另外處理，`shifts` 為空陣列時顯示即可。

Feature Test 斷言（沿用既有 seam，重寫/新增下列 slice）：

- 未登入導向 `/login`（既有行為不變）。
- 草稿班表底下的班次不會出現在任何人的 `/my-schedule`，不分身份（既有規則不變）。
- **一般員工**：已發布班表下，只看到自己的班次，看不到其他員工的班次（沿用 Phase 3 既有規則與既有測試，只是額外斷言回傳的那筆自己的班次帶了正確的 `employee_name`）。
- **管理職**：已發布班表下，看到全體員工的已發布班次，每筆都帶正確的 `employee_name`（**明確取代**舊測試 `test_manager_my_schedule_is_not_admin_overview`——這條舊規則對管理職本次被推翻，對一般員工不受影響）。
- 整月完全沒有已發布班次時，顯示 `尚無已發布班表`，`shifts` 為空陣列（不分身份）。
- 管理職透過 `/schedules/{month}/shifts` 新增/移除班次後：管理職查看 `/my-schedule` 立即反映全體最新狀態；一般員工查看 `/my-schedule` 只反映自己相關的最新狀態（沿用既有 live-state 規則，依身份延伸驗證）。

## Frontend：行事曆元件

檔案：`resources/js/Pages/MySchedule.vue`（整頁重寫呈現方式，保留既有 `isManager` 導覽連結邏輯）。

要求：

- 用純 CSS Grid（7 欄，比照一般月曆排版）+ 原生 JS `Date` 計算當月每一天、每天對應星期幾、月初對齊；不引入 FullCalendar 或任何行事曆套件。月份運算邏輯可直接參考 `Schedule.vue` 已有的 `moveMonth`/`lastDay` 寫法，保持風格一致。
- 每個日期格子內分「早班」「晚班」兩區塊，各自列出 `shifts` 陣列中屬於當天當班次的所有員工姓名（用 `computed` 依 `date`+`slot` 分組，前端分組即可，不需要後端改變回傳結構為巢狀）。
- 目前登入者自己的班次（`shift.employee_id === $page.props.auth.employee.id`，`auth.employee` 是既有 shared prop，不需新增）用明顯的樣式區別（例如 `bg-zinc-950 text-white` 或等價的高對比樣式），其他人的班次用一般樣式。
- 沒有任何已發布班次的格子維持空白，不需要額外提示文字（整月完全沒有資料時才在頁面層級顯示既有的 `尚無已發布班表` 訊息）。
- 月份切換：上一月/下一月連結，比照 `Schedule.vue` 的既有寫法與樣式慣例（Tailwind、`bg-zinc-50`/`border-zinc-200`/`text-zinc-950` 色調）。
- 管理職的「前往班表管理」連結維持在頁面上（不動既有邏輯）。
- 不加新的 npm 依賴、不加新 UI 元件庫。

## TDD Slice Plan

每一步都先寫一個 Feature Test 看它 RED，再用最小實作讓它 GREEN。

1. `GET /my-schedule`：一般員工（正職／兼職）維持只看到自己的已發布班次，回傳的那筆額外帶正確的 `employee_name`（延伸既有測試，不是新規則）。
2. `GET /my-schedule`：草稿班表的班次不出現，不分身份（沿用既有規則）。
3. `GET /my-schedule`：管理職登入後看到全體員工的已發布班次，每筆帶正確的 `employee_name`（明確取代 `test_manager_my_schedule_is_not_admin_overview` 這條舊規則）。
4. `GET /my-schedule`：整月無已發布班次時顯示既有 empty state 訊息，不分身份。
5. `GET /my-schedule`：管理職新增/移除班次後，管理職查看反映全體最新狀態、一般員工查看只反映自己的最新狀態（依身份延伸既有 live-state 測試）。

## Acceptance Checklist

- `GET /my-schedule`：管理職看到整月所有員工的已發布班次；一般員工只看到自己的已發布班次。兩者每筆都帶 `employee_name`。
- 草稿班表班次仍然完全不可見，不分身份。
- 管理職與一般員工共用同一套行事曆呈現元件，差別只在資料範圍（後端過濾）與管理職多一個「前往班表管理」連結，不是前端另外做兩套畫面。
- 前端改為月曆網格呈現，早/晚班分開列出員工姓名。
- 目前登入者自己的班次有明顯視覺區別。
- 沒有引入新的 npm 依賴或行事曆套件。
- `/schedules/{month}`（管理職後台）與其編輯功能完全不受影響，本次不動那個頁面。
- 舊測試 `test_manager_my_schedule_is_not_admin_overview` 的假設被本次需求明確推翻（僅針對管理職），需要重寫或移除，不是遺漏；一般員工「看不到其他人」的既有測試必須繼續維持綠燈，不能被改壞。

## Ambiguities — Resolved by Emperor（2026-08-05）

1. **是否所有員工都能看到彼此的班表（含姓名）**：**只有管理職可以**。正職／兼職維持 Phase 3 原本規則，只看得到自己的班次；「員工看不到其他員工的 Shift」這條規則對一般員工繼續有效，本次只新增管理職的例外，不是全面推翻。
2. **`/my-schedule` 是否需要編輯能力**：**不需要**，明確裁示「readonly 即可」，編輯維持管理職專屬、只在 `/schedules/{month}` 進行。
3. **呈現形式**：**行事曆（月曆）形式**，取代目前的清單呈現，不分管理職或一般員工都套用同一套呈現元件——差別在後端回傳的資料範圍，不是前端做兩套畫面。

## Ambiguities — Left to Worker

若 Emperor 未另行裁示，下列可作為實作預設：

1. **自己班次的視覺區別方式**（底色/粗體/邊框等）：worker 自行決定，只要能讓使用者一眼分辨即可，不影響外部驗收行為。
2. **月曆格子在沒有排班時的呈現**：留白即可，不需要額外的「無班次」文字，避免視覺雜訊。
3. **週首從星期日還是星期一開始**：worker 自行決定，這是純呈現細節，不是業務規則，不影響任何 Feature Test 斷言。
4. **`employee_name` 之外是否需要額外顯示 `employee_type`**（例如標示兼職／正職）：非必要，worker 可視畫面空間決定是否加註，不影響驗收。
