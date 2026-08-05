# Dev Brief 0009：自動排班建議新增「每人每月最低工作班次」

## 背景

自動排班建議（`docs/dev-briefs/0005-phase5-auto-schedule.md`）目前只有兩個可調權重目標：每班次最低出勤人數、公平分配。Emperor 要求新增第三個目標：**每人每月最低工作班次**，確保排班結果盡量讓每位員工至少排到一定數量的班次。

兩個既有的資料/哲學問題已裁示：

1. **硬性或軟性**：**軟性加權目標**，與既有兩項同樣地位。延續 `ADR-0001` 的既有哲學——不設任何不可破的硬性下限，人手不足時仍要能產出 best-effort，不回「無解」。
2. **「小時」怎麼算**：`Shift` 資料模型目前沒有實際工時欄位，只有早班/晚班兩種。裁示**早班／晚班固定各 4 小時**，不新增資料表欄位。對外呈現時把「最低工作小時」改敘述成「**最低工作班次**」（班次數 × 4 小時 = 工時，換算交給使用者自己心算，介面上用文字提示 4 小時/班），並在既有選班次的下拉選單旁標註「（4 小時）」讓使用者隨時看得到這個換算基準。

## Scope

### 後端：`POST /schedules/{month}/auto-suggest` 新增第三個評分維度

- 新增 request 參數：
  - `minimum_monthly_shifts`：整數，該月每位員工的最低工作班次目標（軟性，不保證達成）。
  - `minimum_shifts_weight`：整數 0-100，這個目標的權重，與既有 `minimum_headcount_weight`、`fair_distribution_weight` 同樣地位。
- 評分公式新增一項（沿用既有 `headcount_need_score`／`fairness_score` 的風格）：
  ```text
  shift_floor_score = max(0, minimum_monthly_shifts - employee_monthly_assignment_count)
  ```
  加進總分：
  ```text
  score =
    minimum_headcount_weight * headcount_need_score
    + fair_distribution_weight * fairness_score
    + minimum_shifts_weight * shift_floor_score
    - day_off_penalty - conflict_pair_penalty - part_time_full_day_penalty
  ```
  意思：目前月班次數還沒達到 `minimum_monthly_shifts` 的員工，會被加分、更容易雀屏中選；已經達標的人這項貢獻歸零，不會被扣分。
- 驗證規則：
  - `minimum_monthly_shifts`：`required`、`integer`、`between:0,62`（一個月最多 31 天 × 2 班次 = 62，務實上限）。
  - `minimum_shifts_weight`：`required`、`integer`、`between:0,100`。
  - 既有「至少一個權重必須大於 0」規則擴大為**三個權重加總必須大於 0**（`minimum_headcount_weight + fair_distribution_weight + minimum_shifts_weight > 0`），錯誤訊息沿用同一個 `weights` key，不新增 key。
- Tie-breaker、候選池篩選、day-off/conflict/part-time 罰分、`additive` 模式、published-schedule 擋下等既有規則全部不變，只是總分公式多一項。

### 前端：`Schedule.vue`「自動排班建議」表單

- 新增兩個欄位：「最低工作班次」（`minimum_monthly_shifts`，number input，`min=0 max=62`）、「最低工作班次權重」（`minimum_shifts_weight`，number input，`min=0 max=100`），排版比照既有三個欄位（同一個 `md:grid-cols-*` 表單列，worker 自行決定要不要因此把 grid 欄數從 4 調整為更多欄或換行，不影響驗收）。
- 「最低工作班次」欄位旁加提示文字，例如「每班 4 小時」，讓使用者知道換算基準（不需要精確到讓使用者自己再算一次，文字提示即可）。
- `autoForm` 新增對應欄位與預設值（worker自行決定合理預設值，例如 `minimum_monthly_shifts: 0`、`minimum_shifts_weight: 0`，代表預設不啟用這個新目標，維持既有行為不被意外改變）。
- 顯示 `autoForm.errors.minimum_monthly_shifts`、`autoForm.errors.minimum_shifts_weight`。

### 前端：早/晚班下拉選單標註 4 小時

以下兩處既有的「班次」下拉選單（`<option>早班</option>`／`<option>晚班</option>`），選項文字改成「早班（4 小時）」／「晚班（4 小時）」：

- `resources/js/Pages/Schedule.vue`：指派班次表單的「班次」欄位。
- `resources/js/Pages/MySchedule.vue`：調班申請表單，`reassign` 模式的「目標班次」欄位。

不做：不新增 `Shift` 資料表欄位；不做「已達最低工作班次」的員工清單/報表；不做員工類別（管理職/正職/兼職）各自不同的最低班次目標——全體員工共用同一個輸入值，比照 `minimum_headcount` 現有設計（單一全域數字，不分身份）；`PendingReviews.vue` 純顯示班次的地方（非下拉選單）不用加註 4 小時字樣。

## Authoritative Terms

沿用 `CONTEXT.md` 既有詞彙：`班次（Shift）`、`自動排班建議（Auto-Schedule Suggestion）`。本階段不新增詞彙——「最低工作班次」是既有「班次」詞彙的自然延伸用法，不需要寫進 glossary。

## Testing Seam

唯一測試 seam：Laravel Feature Test（HTTP 層），延續 Phase 5 既有慣例，`tests/Feature/AutoScheduleSuggestionTest.php`。

前端表單新增欄位無自動化測試（延續全專案既有的前端 TDD 例外慣例），改用手動瀏覽器驗證。

## TDD Slice Plan

每一步都先寫一個 Feature Test 看它 RED，再用最小實作讓它 GREEN。

1. `POST /schedules/{month}/auto-suggest`：`minimum_monthly_shifts` 缺漏或超出 `0..62` 範圍時 validation fail，DB 不變。
2. `POST /schedules/{month}/auto-suggest`：`minimum_shifts_weight` 缺漏或超出 `0..100` 範圍時 validation fail，DB 不變。
3. `POST /schedules/{month}/auto-suggest`：三個權重皆為 0 時 validation fail（延伸既有「兩個權重皆為 0」測試，改成三個都要驗證到）。
4. `POST /schedules/{month}/auto-suggest`：只開 `minimum_shifts_weight`（其餘兩個權重為 0）且 `minimum_monthly_shifts` 大於現有分配數時，尚未達標的員工會被優先選中，直到達標或人力耗盡。可設計 fixture：兩位員工其中一位月初已有若干筆既有 Shift（視為已達標或接近達標），另一位完全沒有，執行後該月新產生的班次應該優先分配給還沒達標的那位。
5. `POST /schedules/{month}/auto-suggest`：`minimum_monthly_shifts` 設定為 0 時（或該權重為 0）不影響既有兩權重的既有測試結果（回歸驗證，確認新增項不破壞 Phase 5 既有行為）。
6. `POST /schedules/{month}/auto-suggest`：已達到 `minimum_monthly_shifts` 的員工，這項分數貢獻為 0，不會被倒扣分（確認 `max(0, ...)` 邊界正確，不會讓已達標者變成負分而被排除候選）。

## Acceptance Checklist

- 新增 `minimum_monthly_shifts`、`minimum_shifts_weight` 兩個 request 參數，驗證規則如上。
- 三個權重的「至少一個大於 0」規則正確涵蓋新權重。
- 評分公式新增 `shift_floor_score` 項，未達標者加分、已達標者不倒扣。
- 沒有新增資料表欄位，沒有新增 `Shift` 相關 migration。
- 既有 Phase 5 全部驗收項目（additive、published 擋下、day-off/conflict 罰分、best-effort 不回無解等）維持不變，不因新增第三個維度被改壞。
- `Schedule.vue` 自動排班建議表單新增對應兩個欄位並顯示錯誤訊息。
- `Schedule.vue`、`MySchedule.vue` 的班次下拉選單標註「（4 小時）」。
- Phase 5 既有 29 個測試維持綠燈。

## Ambiguities — Resolved by Emperor（2026-08-05）

1. **硬性或軟性**：軟性加權目標，與既有兩項同地位，不設硬性下限。
2. **工時換算**：早/晚班固定各 4 小時，不新增資料表欄位；對外用「最低工作班次」描述，並在既有班次下拉選單旁標註「（4 小時）」提示換算基準。

## Ambiguities — Left to Worker

1. **`minimum_monthly_shifts`／`minimum_shifts_weight` 的前端預設值**：建議 `0`／`0`（代表預設不啟用，維持既有行為），worker 可視 UX 調整，不影響驗收。
2. **自動排班建議表單的 grid 排版**（原本 4 欄，現在要放 5 個欄位＋送出按鈕）：worker 自行決定要不要換行或調整欄數，純呈現細節。
3. **是否要在 `auto_schedule_summary` 回傳新增這項目標的達成狀況**（例如列出哪些員工還沒達到最低班次數）：本階段不要求，`不做` 清單已明訂不做報表；如果 worker 覺得順手可以加，但不是驗收項目，不加也不算遺漏。
