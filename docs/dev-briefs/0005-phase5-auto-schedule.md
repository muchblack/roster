# Phase 5 Dev Brief：自動排班建議

## Scope

本階段只實作 User Stories 19-22：

- 管理職可對某一整月觸發自動排班建議（Auto-Schedule Suggestion）。
- 自動排班建議需考量目前 live DB state：
  - 固定公休（Recurring Day Off）
  - 已核准臨時公休（Ad-hoc Day Off）
  - 已核准調班（Shift Swap）後的現有 `Shift` 結果
  - 排班衝突（Scheduling Conflict）
  - 每班次最低出勤人數
  - 公平分配
- 管理職可調整「最低出勤人數」與「公平分配」兩個目標的相對權重。
- 自動排班建議產出的內容是初稿：直接寫入既有 `Schedule` / `Shift`，且 schedule 狀態為 `draft`，管理職後續使用 Phase 3 既有 assign/remove routes 自由調整後再發布。

不做：新的 suggestion table、班表版本、審核流程、通知、匯出、勞基法工時檢查、計薪或出勤時數統計、ShiftSwapRequest 新行為、ConflictPair 新 UI、自動發布。

## Authoritative Terms

使用 `CONTEXT.md` 的詞彙：

- 自動排班建議（Auto-Schedule Suggestion）
- 班次（Shift）
- 員工類別（Staff Type）
- 管理職、正職、兼職
- 固定公休（Recurring Day Off）
- 臨時公休（Ad-hoc Day Off）
- 調班（Shift Swap）
- 排班衝突（Scheduling Conflict）
- 班表狀態（Schedule Status）
- 班表週期（Schedule Cycle）

避免使用 `CONTEXT.md` 列出的替代詞，例如「自動排班」、「排班演算法」、「時段」、「班別」、「職務」、「職等」、「請假」、「休假」、「換班」、「互斥」、「不合」、「班表版本」。

## Testing Seam

唯一測試 seam：Laravel Feature Test（HTTP 層）。

測試必須送出真實 HTTP request，走 route closure -> Model -> DB。不要 mock 內部 service、repository 或 model method。斷言 HTTP response、session data、Inertia props 與資料庫最終狀態。

延續 Phase 1-4 慣例：

- route 寫在 `routes/web.php`，先用 closure；只有在單一 closure 明顯不可讀時才抽出最小 helper。
- 管理職授權以 `employee_type === 'manager'` 判斷。
- 非管理職用 `abort_unless(..., 403)` 或等價 `abort(403)`。
- 成功寫入後優先 `return back()`。
- validation 失敗走 Laravel session validation errors。
- 軟性資訊使用 session，建議新增 `auto_schedule_summary`，不要塞進 `warning`，因為未達最低出勤人數是建議結果資訊，不是手動儲存警示。

## Data Model Expectations

不新增核心資料表。

本階段重用既有：

- `Employee`
- `Schedule`
- `Shift`
- `RecurringDayOffRule`
- `AdHocDayOffRequest`
- `ShiftSwapRequest`
- `ConflictPair`

建模決定：

- 自動排班建議不是獨立實體，不建立 `auto_schedule_suggestions` 或類似 table。
- 產出結果直接寫入 `shifts`。
- 目標月份的 `Schedule` 若不存在，建立 `draft` schedule。
- 產出後的 `Schedule.status` 必須是 `draft`，除非 Emperor 裁示允許對 published schedule 直接 bulk regenerate。
- 已核准調班不需重新讀 `ShiftSwapRequest` 計算；Phase 4 核准已把 live `Shift` 更新完成，本階段只讀目前 `shifts`。
- 待審核或已拒絕調班不影響自動排班建議。
- 已核准臨時公休以 `ad_hoc_day_off_requests.status = approved` 判定；待審核與已拒絕不影響候選人評分。

## Route List

### `POST /schedules/{month}/auto-suggest`

角色：管理職。

用途：針對 `{month}` 產生整月自動排班建議，寫入該月 `Schedule` 的 `Shift`。

Path：

- `{month}` 使用 `YYYY-MM`，例如 `/schedules/2026-08/auto-suggest`。

Request：

```json
{
  "minimum_headcount": 2,
  "minimum_headcount_weight": 70,
  "fair_distribution_weight": 30
}
```

Validation/Authorization：

- 呼叫者必須登入且為管理職。
- `{month}` required，格式必須是 `YYYY-MM`。
- `minimum_headcount_weight` required，integer，`0..100`。
- `fair_distribution_weight` required，integer，`0..100`。
- `minimum_headcount_weight + fair_distribution_weight` 必須大於 `0`。
- `minimum_headcount` required，integer，`1..20`（務實上限，Emperor 已裁示採 per-trigger 設定，見 Ambiguities 第 1 項）。
- 若 target month 已有 `published` schedule，validation fail 且 DB 不變（Emperor 已裁示，見 Ambiguities 第 3 項）。
- 若 target month 已有既有 `Shift`，採 additive：只補未達 `minimum_headcount` 的 date+slot（Emperor 已裁示，見 Ambiguities 第 2 項）。

Feature Test 斷言：

- 未登入呼叫導向 `/login`，DB 不變。
- 非管理職呼叫回 `403`，DB 不變。
- invalid month、invalid weights、兩個 weight 都是 0、invalid `minimum_headcount` 時 validation fail，DB 不變。
- 管理職 valid request：
  - response redirect。
  - 若該月沒有 `schedules` row，DB 建立一筆 `month=YYYY-MM-01`、`status=draft` 的 `Schedule`。
  - DB 寫入該月 morning/evening 的 `Shift` 建議。
  - 不建立任何 suggestion 專用 table row。
  - response session 帶 `auto_schedule_summary`，至少包含每個日期/班次的實際人數、minimum headcount、是否未達最低出勤人數。
- 自動排班建議不得產生同一員工同一天同一班次重複 `Shift`。
- 員工命中固定公休或已核准臨時公休時，仍可在極端人力不足情境被選入，但分數必須大幅降低；若有其他合理候選人，應優先避開。
- 待審核臨時公休不降低分數。
- 排班衝突為軟性評分懲罰；若人力不足仍可產生含排班衝突的建議，不可回「無解」。
- 人力不足時仍回 redirect 並寫入 best-effort `Shift`，session summary 標示未達最低出勤人數，不拋 exception、不 validation fail。
- 權重改變應可改變結果：同一 fixture 下，提高 `fair_distribution_weight` 時，員工月總 Shift 分配差距應小於或等於最低出勤人數權重較高的結果。

## Algorithm Specification

使用簡單 greedy/scoring pass。不要導入 simulated annealing、ILP、背景 job、queue 或新 dependency。

### Candidate Pool

每個日期 + 班次都從所有 `employees` 取候選人，包含管理職、正職、兼職。

原因：ADR-0001 明確要求沒有不可破硬約束，最低出勤人數、公平分配皆為軟性加權目標。固定公休、臨時公休、排班衝突與兼職整天班也應維持「儘量避開，但必要時仍可產出 best-effort」的精神；因此 day-off hit 不從候選池移除，而是重罰。

唯一硬性排除：

- 該員工已在同一天同一班次有 `Shift`，避免違反 `shifts` unique constraint。
- Emperor 若裁示 additive mode，已存在於該 date+slot 的員工視為已滿足部分 headcount，不再次新增。

### Iteration Order

1. 建立或取得目標月份 `Schedule`。
2. 依日期由小到大、班次 `morning` 再 `evening` 迭代。
3. 每個 date+slot 先計算既有 headcount。
4. 若採 additive mode，只補到 minimum headcount；若採 wipe-and-regenerate，先清空該月 shifts 再從 0 補到 minimum headcount。
5. 每次選一名目前分數最高的候選人建立 `Shift`，建立後即更新該員工本月 assignment counts，再選下一名。
6. 若候選池已無可新增人員但仍低於 minimum headcount，停止該班次並在 summary 標示 shortfall；不可丟出無解錯誤。

### Scoring

每個候選人的分數以較高者優先：

```text
score =
  minimum_headcount_weight * headcount_need_score
  + fair_distribution_weight * fairness_score
  - day_off_penalty
  - conflict_pair_penalty
  - part_time_full_day_penalty
```

建議 MVP 常數：

- `headcount_need_score = max(0, minimum_headcount - current_headcount)`；同一 date+slot 內所有候選人相同，用來讓最低出勤人數權重保持語意清楚。
- `fairness_score = max_monthly_assignment_count - employee_monthly_assignment_count + 1`；目前班次越少者越高。
- `day_off_penalty = 1000`，若候選人在該日期命中固定公休或已核准臨時公休。
- `conflict_pair_penalty = 300`，若候選人與該 date+slot 已排員工形成排班衝突。
- `part_time_full_day_penalty = 100`，若候選人是兼職且同日另一班次已被指派；此項是否啟用需 Emperor 裁示。

Tie-breaker 必須 deterministic，避免測試 flaky：

1. score 高者優先。
2. `employee_monthly_assignment_count` 低者優先。
3. `employees.id` 小者優先。

### Result Summary

response session `auto_schedule_summary` 建議格式：

```php
[
    'month' => '2026-08',
    'created_shift_count' => 62,
    'shortfalls' => [
        ['date' => '2026-08-15', 'slot' => 'morning', 'assigned' => 1, 'minimum_headcount' => 2],
    ],
]
```

測試只需斷言穩定欄位；不要斷言完整排序或內部 score 數字，除非該 slice 的目的就是驗證權重效果。

## TDD Slice Plan

每一步都先寫一個 Feature Test 看它 RED，再用最小實作讓它 GREEN。不要先批次寫完所有測試。

1. `POST /schedules/{month}/auto-suggest`：未登入者不可觸發自動排班建議。
2. `POST /schedules/{month}/auto-suggest`：非管理職不可觸發自動排班建議。
3. `POST /schedules/{month}/auto-suggest`：invalid `{month}` validation fail，DB 不變。
4. `POST /schedules/{month}/auto-suggest`：invalid weights validation fail，DB 不變。
5. `POST /schedules/{month}/auto-suggest`：管理職 valid request 會建立該月 draft Schedule。
6. `POST /schedules/{month}/auto-suggest`：管理職 valid request 會為整月每天 morning/evening 建立 Shift。
7. `POST /schedules/{month}/auto-suggest`：產生的 Shift date 全部落在 target month。
8. `POST /schedules/{month}/auto-suggest`：不會建立同一員工同一天同一班次重複 Shift。
9. `POST /schedules/{month}/auto-suggest`：員工命中每週固定公休時，若有其他候選人，建議優先避開該員工。
10. `POST /schedules/{month}/auto-suggest`：員工命中每月固定公休時，若有其他候選人，建議優先避開該員工。
11. `POST /schedules/{month}/auto-suggest`：每月固定日期大於短月份最後一天時，沿用 Phase 2 規則在月底命中並優先避開。
12. `POST /schedules/{month}/auto-suggest`：員工有已核准臨時公休時，若有其他候選人，建議優先避開該員工。
13. `POST /schedules/{month}/auto-suggest`：待審核或已拒絕臨時公休不影響候選人排序。
14. `POST /schedules/{month}/auto-suggest`：已核准調班後的 live `Shift` 被視為既有排班狀態，不另外讀 pending/rejected ShiftSwapRequest。
15. `POST /schedules/{month}/auto-suggest`：排班衝突 pair 在同一天同一班次時產生分數懲罰，若有其他候選人會優先避開。
16. `POST /schedules/{month}/auto-suggest`：排班衝突在同日不同班次不算衝突，不影響候選人排序。
17. `POST /schedules/{month}/auto-suggest`：兼職員工同日已排另一班次時，建議優先選其他候選人（Emperor 已裁示啟用 `part_time_full_day_penalty`）。
18. `POST /schedules/{month}/auto-suggest`：提高 `minimum_headcount_weight` 時，結果優先補足每班次人數。
19. `POST /schedules/{month}/auto-suggest`：提高 `fair_distribution_weight` 時，結果讓員工月總 Shift 數更平均。
20. `POST /schedules/{month}/auto-suggest`：人力不足仍產生 best-effort draft，不回無解、不丟 exception，summary 標出 shortfall。
21. `POST /schedules/{month}/auto-suggest`：response session 帶 `auto_schedule_summary`，包含 created count 與 shortfalls。
22. `GET /schedules/{month}`：自動排班建議寫入後，管理職可在既有 schedule admin view 看到 draft shifts。
23. `GET /my-schedule`：自動排班建議維持 draft，員工看不到。
24. `POST /schedules/{month}/publish` + `GET /my-schedule`：發布後員工可看到自動排班建議產生的 Shift。
25. `POST /schedules/{month}/shifts` / `DELETE /schedules/{month}/shifts/{shift}`：自動排班建議後仍可用既有 Phase 3 routes 手動新增/移除 Shift。
26. `POST /schedules/{month}/auto-suggest`：既有 Shift（例如手動指派或調班核准結果）在觸發後保持不變，只補未達標的 date+slot（additive）。
27. `POST /schedules/{month}/auto-suggest`：目標月份已是 `published` 時 validation fail，Shift 不變。
28. `POST /schedules/{month}/auto-suggest`：不建立任何自動排班建議專用資料表或持久化 request/score row。

## Acceptance Checklist

- 所有新測試都是 HTTP Feature Test。
- 沒有 mock 內部 service/repository/model。
- 只新增自動排班建議行為；不新增發布、匯出、通知、審核或計薪功能。
- route 使用 `POST /schedules/{month}/auto-suggest`。
- 管理職才能觸發自動排班建議。
- 自動排班建議以整月為範圍。
- 結果寫入既有 `Schedule` / `Shift`，不是 suggestion table。
- 產出 schedule 為 `draft`，員工端看不到；發布後才可見。
- 固定公休與已核准臨時公休會被演算法重罰並儘量避開。
- 待審核與已拒絕臨時公休不影響結果。
- 已核准調班透過 live `Shift` 自然反映。
- 排班衝突是軟性評分懲罰，不阻擋產出。
- 最低出勤人數與公平分配皆為 soft weighted objectives。
- 人力不足仍產出 best-effort，不存在「無解」錯誤路徑。
- session summary 能指出未達最低出勤人數的 date+slot。
- 不加入 simulated annealing、ILP、新 dependency、queue 或背景 job。

## Ambiguities — Resolved by Emperor (2026-07-30)

1. **每班次最低出勤人數的來源**：**每次觸發時由管理職自行傳入**，作為 request parameter（與兩個權重參數一致），不做全域設定頁。
2. **既有 Shift 的處理方式**：**Additive**，只補未達 `minimum_headcount` 的 date+slot，保留既有安排（含手動指派與調班核准結果）不動。不做 wipe-and-regenerate。
3. **published schedule 是否允許 bulk auto-suggest**：**只允許 `draft` 狀態**。若目標月份 schedule 已是 `published`，`POST /schedules/{month}/auto-suggest` validation fail，DB 不變。
4. **兼職整天班在自動排班建議中的處理**：**啟用 `part_time_full_day_penalty`，主動儘量避免**，與固定公休、排班衝突用同一套「儘量避開但必要時仍可產出」哲學一致。
5. **公平分配的衡量尺度**：**以整月總 Shift 數平衡**，不拆分 morning/evening（避免 MVP 階段引入雙維度平衡的額外複雜度，之後有實際需求再擴充）。

需補的 TDD slice 調整：slice 26（既有 Shift 處理）固定驗證 additive、slice 27（published schedule）固定驗證 validation fail 而非允許執行。

## Ambiguities — Left to Worker

若 Emperor 未另行裁示，下列可作為實作預設：

- 使用 greedy/scoring pass，不做 optimizer。
- 候選人包含所有 employee types，day-off hit 只重罰不硬性排除。
- Tie-breaker 固定為 score 高、月總 Shift 少、employee id 小。
- summary 只進 session，不持久化。
- score 常數先寫在 route closure 附近；等 Phase 5 之後有第二個 caller 再抽 service/config。
