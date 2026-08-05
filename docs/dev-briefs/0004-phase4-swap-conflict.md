# Phase 4 Dev Brief：調班與排班衝突

## Scope

本階段只實作 User Stories 13-18：

- 員工可提出調班（Shift Swap）申請：
  - 與同事既有 Shift 互換。
  - 將自己的既有 Shift 改派到不同日期/班次。
- 調班是「仍需上班」，不是公休；不得刪除申請人的工作義務。
- 調班狀態機：`pending`、`approved`、`rejected`。
- 調班只有管理職核准後才正式反映到 `Shift`；待審核與已拒絕都不能改動原本 Shift。
- 管理職可建立/刪除排班衝突（Scheduling Conflict）員工組合。
- 當手動指派 Shift 或核准調班後，若兩名排班衝突員工出現在同一天同一班次，系統回傳軟性提醒，但不阻擋儲存。

不做：固定公休、臨時公休新增行為、自動排班建議、匯出、通知、計薪或出勤時數統計、ShiftSwapRequest 通知、ConflictPair 編輯/update UI。

## Authoritative Terms

使用 `CONTEXT.md` 的詞彙：

- 調班（Shift Swap）
- 排班衝突（Scheduling Conflict）
- 班次（Shift）
- 員工類別（Staff Type）
- 管理職、正職、兼職
- 班表狀態（Schedule Status）
- 班表週期（Schedule Cycle）
- 公休（Day Off）

避免使用 `CONTEXT.md` 列出的替代詞，例如「換班」、「排班異動」、「臨時調動時段」、「互斥」、「不合」、「時段」、「班別」。

## Testing Seam

唯一測試 seam：Laravel Feature Test（HTTP 層）。

測試必須送出真實 HTTP request，走 route closure -> Model -> DB。不要 mock 內部 service、repository 或 model method。斷言 HTTP response、session data、Inertia props 與資料庫最終狀態。

延續 Phase 1-3 慣例：

- route 寫在 `routes/web.php`，先用 closure，不新增 controller/service，除非單一 closure 已明顯難以閱讀。
- 管理職授權以 `employee_type === 'manager'` 判斷。
- 非管理職用 `abort_unless(..., 403)` 或等價 `abort(403)`。
- 成功寫入後優先 `return back()`。
- validation 失敗走 Laravel session validation errors。
- 軟性提醒使用 Phase 3 既有 session `warning` 通道，可與兼職整天班、公休命中 warning 並列。

## Data Model Expectations

### `ShiftSwapRequest`

建議欄位：

- `id`
- `requesting_employee_id`：提出調班的員工。
- `source_shift_id`：申請人原本被指派的 Shift。
- `mode`：`swap` 或 `reassign`。
- `target_shift_id`：`mode=swap` 時 required；同事被互換的 Shift。
- `target_date`：`mode=reassign` 時 required；改派後日期。
- `target_slot`：`mode=reassign` 時 required；改派後班次，`morning` 或 `evening`。
- `status`：`pending`、`approved`、`rejected`。
- `reviewed_by_employee_id`：審核管理職；待審核時為 `null`。
- `reviewed_at`：待審核時為 `null`。
- `created_at`
- `updated_at`

建模決定：

- 不另外存 `target_employee_id`。`swap` 的目標員工可從 `target_shift.employee_id` 得出；`reassign` 沒有目標同事。
- `source_shift_id` 與 `target_shift_id` 指向具體 Shift，而不是只存日期/班次，避免核准時找不到原始班次。
- `target_date` / `target_slot` 只用於 `reassign`，`swap` 時必須為 `null`。
- 建立時一律為 `pending`。
- 只有管理職可將 `pending` 改為 `approved` 或 `rejected`。
- 已核准或已拒絕的 request 不可再次審核。
- 待審核 request 不改動 `shifts`。

核准後 Shift 效果：

- `mode=swap`：交換 `source_shift.employee_id` 與 `target_shift.employee_id`，兩筆 Shift 的 `date` / `slot` / `schedule_id` 不變。
- `mode=reassign`：更新 `source_shift` 的 `date`、`slot`，並更新 `schedule_id` 指向目標日期所在月份的 Schedule。若目標月份沒有 Schedule，是否自動建立需先看 Ambiguities。
- 若核准當下 `source_shift` 或 `target_shift` 已不存在，或會違反 `shifts` 的唯一約束，回 validation/HTTP error，request 維持 `pending`，Shift 不變。

### `ConflictPair`

建議欄位：

- `id`
- `employee_a_id`
- `employee_b_id`
- `created_at`
- `updated_at`

約束：

- 兩位 employee 必須存在且不可相同。
- pair 是無方向的；儲存前正規化為較小 id 在 `employee_a_id`、較大 id 在 `employee_b_id`。
- `employee_a_id + employee_b_id` 唯一，反向重複也要 validation fail。
- 管理職可建立與刪除；不做 update。要更改排班衝突組合就刪除重建，沿用 Phase 2 固定公休 delete-only 模式。

### Existing `Shift` Integration

Phase 4 必須擴充 Phase 3 的 `POST /schedules/{month}/shifts`：

- 若新增 Shift 後，同一天同一班次已存在與該員工成對的 ConflictPair 另一方，仍成功建立 Shift。
- response 帶 session `warning`，內容可測且指出有排班衝突。
- 無排班衝突時不新增 conflict warning。

## Route List

### `POST /shift-swaps`

角色：任何已登入員工（管理職、正職、兼職）都可呼叫，只能替自己建立。

用途：建立調班申請。

Swap request：

```json
{
  "mode": "swap",
  "source_shift_id": 10,
  "target_shift_id": 11
}
```

Reassign request：

```json
{
  "mode": "reassign",
  "source_shift_id": 10,
  "target_date": "2026-08-20",
  "target_slot": "evening"
}
```

Validation/Authorization：

- 呼叫者必須登入。
- `mode` required，必須是 `swap` 或 `reassign`。
- `source_shift_id` required，必須存在，且 `source_shift.employee_id` 必須是目前登入員工。
- `source_shift.schedule.status` 必須是 `published`（Emperor 已裁示，見 Ambiguities 第 1 項），否則 validation fail。
- 同一 `source_shift_id` 已有 `pending` 調班申請時，validation fail（Emperor 已裁示，見 Ambiguities 第 3 項）。
- `mode=swap`：
  - `target_shift_id` required、exists。
  - `target_shift_id` 不可等於 `source_shift_id`。
  - `target_date` 與 `target_slot` prohibited。
- `mode=reassign`：
  - `target_date` required、date。
  - `target_date` 必須與 `source_shift.schedule.month` 同月（Emperor 已裁示，見 Ambiguities 第 2 項），否則 validation fail。
  - `target_slot` required，必須是 `morning` 或 `evening`。
  - `target_shift_id` prohibited。
  - 目標日期/班次不可與 `source_shift` 完全相同。
  - 申請人不能已經有另一筆同 `target_date + target_slot` Shift。
- 建立 request 不改動任何 `shifts`。

Feature Test 斷言：

- 未登入呼叫導向 `/login`，DB 不變。
- valid `swap` 後 response redirect；DB 有一筆 `shift_swap_requests`，欄位正確，`status=pending`，審核欄位為 `null`；`shifts` 原資料完全不變。
- valid `reassign` 後 response redirect；DB 有一筆 `shift_swap_requests`，欄位正確，`status=pending`，審核欄位為 `null`；`shifts` 原資料完全不變。
- 不是自己的 `source_shift_id` 會回 `403` 或 validation error，實作時固定一種並測試，DB 不變。
- invalid mode、缺必要欄位、帶錯 mode 欄位、不存在的 Shift、不存在的員工相關資料，都 validation fail 且 DB 不變。

### `POST /shift-swaps/{shiftSwapRequest}/approve`

角色：管理職。

用途：核准 pending 調班並反映到 `Shift`。

Validation/Authorization：

- 呼叫者必須登入且為管理職。
- `{shiftSwapRequest}` 必須存在。
- request 必須是 `pending`。
- 核准當下需要重新檢查相關 Shift 是否仍存在，以及是否會違反 `shifts` 的唯一約束。

Feature Test 斷言：

- 未登入呼叫導向 `/login`，request 與 Shift 不變。
- 非管理職回 `403`，request 與 Shift 不變。
- 管理職核准 `mode=swap`：
  - response redirect。
  - DB 中 request 變為 `status=approved`，`reviewed_by_employee_id` 是目前管理職，`reviewed_at` 不為 `null`。
  - `source_shift.employee_id` 變成原本 `target_shift.employee_id`。
  - `target_shift.employee_id` 變成原本 `source_shift.employee_id`。
  - 兩筆 Shift 的 date/slot 不變。
- 管理職核准 `mode=reassign`：
  - response redirect。
  - request 變為 `approved` 並寫入審核欄位。
  - `source_shift.date` / `source_shift.slot` 變成申請的 `target_date` / `target_slot`。
  - 若跨 Schedule，`source_shift.schedule_id` 需指向 `target_date` 所在月份的 Schedule。
- 待審核前 `/my-schedule` 仍顯示原本 Shift；核准後 `/my-schedule` 反映最新 Shift。
- 已審核 request 再次 approve 回 `422` 或 validation error，request 與 Shift 不變。
- 核准後若形成排班衝突，仍套用 Shift 變更，但 response 帶 session `warning`。
- 核准後若命中固定公休、已核准臨時公休、或造成兼職整天班，同樣套用 Shift 變更，response 帶對應 session `warning`（重用 Phase 3 既有判斷邏輯，Emperor 已裁示，見 Ambiguities 第 5 項）。

### `POST /shift-swaps/{shiftSwapRequest}/reject`

角色：管理職。

用途：拒絕 pending 調班，不改動 `Shift`。

Validation/Authorization：

- 呼叫者必須登入且為管理職。
- `{shiftSwapRequest}` 必須存在。
- request 必須是 `pending`。

Feature Test 斷言：

- 未登入呼叫導向 `/login`，request 與 Shift 不變。
- 非管理職回 `403`，request 與 Shift 不變。
- 管理職拒絕 pending request 後 response redirect。
- DB 中 request 變為 `status=rejected`，`reviewed_by_employee_id` 是目前管理職，`reviewed_at` 不為 `null`。
- 所有相關 Shift 完全不變。
- 已審核 request 再次 reject 回 `422` 或 validation error，request 與 Shift 不變。

### `POST /conflict-pairs`

角色：管理職。

用途：建立一組排班衝突員工 pair。

Request：

```json
{
  "employee_a_id": 2,
  "employee_b_id": 3
}
```

Validation/Authorization：

- 呼叫者必須登入且為管理職。
- `employee_a_id` required、exists:employees,id。
- `employee_b_id` required、exists:employees,id、different from `employee_a_id`。
- pair 無方向；`2+3` 已存在時，`3+2` 也必須 validation fail。

Feature Test 斷言：

- 未登入呼叫導向 `/login`，DB 不變。
- 非管理職回 `403`，DB 不變。
- 管理職 valid request 後 response redirect；DB 有一筆 normalized `conflict_pairs`。
- same employee、employee 不存在、重複 pair 都 validation fail 且 DB 不變。

### `DELETE /conflict-pairs/{conflictPair}`

角色：管理職。

用途：刪除一組排班衝突設定。

Validation/Authorization：

- 呼叫者必須登入且為管理職。
- `{conflictPair}` 必須存在。

Feature Test 斷言：

- 未登入呼叫導向 `/login`，DB 不變。
- 非管理職回 `403`，DB 不變。
- 管理職可刪除 pair，response redirect，DB 該筆消失。

### `POST /schedules/{month}/shifts`（Phase 3 route extension）

角色：管理職。

用途：延續 Phase 3 手動指派 Shift，新增排班衝突 warning。

新增 Feature Test 斷言：

- 若目標 Shift 原本已有 ConflictPair 的另一名員工，同一 date + slot 指派仍成功寫入。
- response 帶 session `warning`，內容指出排班衝突。
- 若同兩名員工在同一天不同 slot，不回傳排班衝突 warning。
- 若沒有 ConflictPair，不回傳排班衝突 warning。
- 既有兼職整天班與公休命中 warning 仍可同時存在；不要求 warning 順序。

## TDD Slice Plan

每一步都先寫一個 Feature Test 看它 RED，再用最小實作讓它 GREEN。不要先批次寫完全部測試。

### ShiftSwapRequest Slices

1. `POST /shift-swaps`：未登入者不可建立調班申請。
2. `POST /shift-swaps`：員工可建立 `swap` 調班申請，DB 寫入 `pending`，原 Shift 不變。
3. `POST /shift-swaps`：員工可建立 `reassign` 調班申請，DB 寫入 `pending`，原 Shift 不變。
4. `POST /shift-swaps`：不能替別人的 `source_shift_id` 建立調班申請，DB 不變。
5. `POST /shift-swaps`：invalid mode / 缺 mode-specific 欄位 / 多帶 prohibited 欄位會 validation fail 且 DB 不變。
5a. `POST /shift-swaps`：`source_shift` 屬於 draft schedule 時 validation fail，DB 不變。
5b. `POST /shift-swaps`：`mode=reassign` 的 `target_date` 跨到不同月份時 validation fail，DB 不變。
5c. `POST /shift-swaps`：同一 `source_shift_id` 已有 pending 申請時，再次申請 validation fail，DB 不變。
6. `POST /shift-swaps/{id}/approve`：未登入者不可核准調班。
7. `POST /shift-swaps/{id}/approve`：非管理職不可核准調班，request 與 Shift 不變。
8. `POST /shift-swaps/{id}/approve`：管理職可核准 `swap`，兩筆 Shift 交換 `employee_id`，request 寫入 `approved` 與審核欄位。
9. `POST /shift-swaps/{id}/approve`：管理職可核准 `reassign`，source Shift 改為 target date/slot，request 寫入 `approved` 與審核欄位。
10. `POST /shift-swaps/{id}/approve`：核准前 `/my-schedule` 顯示原本 Shift；核准後 `/my-schedule` 顯示調班後 Shift。
11. `POST /shift-swaps/{id}/approve`：已審核 request 不可再次核准，request 與 Shift 不變。
12. `POST /shift-swaps/{id}/approve`：核准當下若相關 Shift 已不存在或會違反唯一約束，回 validation/HTTP error，request 維持 `pending`，Shift 不變。
13. `POST /shift-swaps/{id}/reject`：未登入者不可拒絕調班。
14. `POST /shift-swaps/{id}/reject`：非管理職不可拒絕調班，request 與 Shift 不變。
15. `POST /shift-swaps/{id}/reject`：管理職可拒絕 pending request，寫入 `rejected` 與審核欄位，Shift 不變。
16. `POST /shift-swaps/{id}/reject`：已審核 request 不可再次拒絕，request 與 Shift 不變。

### ConflictPair Slices

17. `POST /conflict-pairs`：未登入者不可建立排班衝突。
18. `POST /conflict-pairs`：非管理職不可建立排班衝突。
19. `POST /conflict-pairs`：管理職可建立 normalized ConflictPair。
20. `POST /conflict-pairs`：same employee / 不存在 employee / 反向重複 pair validation fail，DB 不變。
21. `DELETE /conflict-pairs/{id}`：未登入者不可刪除排班衝突。
22. `DELETE /conflict-pairs/{id}`：非管理職不可刪除排班衝突。
23. `DELETE /conflict-pairs/{id}`：管理職可刪除 ConflictPair，DB 該筆消失。

### Scheduling Conflict Warning Slices

24. `POST /schedules/{month}/shifts`：手動指派造成排班衝突時，Shift 仍成功寫入，response 帶 session `warning`。
25. `POST /schedules/{month}/shifts`：同一 ConflictPair 在同一天不同 slot 不算排班衝突，不帶 conflict warning。
26. `POST /schedules/{month}/shifts`：沒有 ConflictPair 時不帶 conflict warning，既有 Phase 3 warning 行為保持不變。
27. `POST /shift-swaps/{id}/approve`：核准 `swap` 後若造成排班衝突，Shift 仍成功交換，response 帶 session `warning`。
28. `POST /shift-swaps/{id}/approve`：核准 `reassign` 後若造成排班衝突，Shift 仍成功改派，response 帶 session `warning`。
29. `POST /shift-swaps/{id}/approve`：核准後若命中固定公休/已核准臨時公休/兼職整天班，response 帶對應 session `warning`（重用 Phase 3 warning 邏輯）。

## Acceptance Checklist

- 所有新測試都是 HTTP Feature Test。
- 沒有 mock 內部 service/repository/model。
- 只新增 `ShiftSwapRequest`、`ConflictPair`，並擴充既有 Shift 指派/調班核准 warning。
- 調班建立時只產生 `pending` request，不改 Shift。
- 調班只有管理職可審核。
- 核准 `swap` 才交換兩筆 Shift 的員工。
- 核准 `reassign` 才更新原 Shift 的日期/班次。
- 拒絕調班不改任何 Shift。
- 已審核調班不可再次審核。
- 排班衝突 pair 無方向且不可重複。
- 排班衝突只回傳軟性提醒，不阻擋手動指派或調班核准。
- 不加入自動排班建議、匯出、通知、計薪或出勤時數統計。

## Ambiguities — Resolved by Emperor (2026-07-30)

1. **調班是否只能針對已發布班表提出**：**只能對已發布班次提出**。`POST /shift-swaps` 新增驗證：`source_shift.schedule.status` 必須是 `published`，否則 validation fail、DB 不變。理由：員工本來就看不到草稿班次，開放對草稿申請調班會變成對自己看不到的東西申請調整。需補 TDD slice：對 draft schedule 底下的 Shift 建立調班申請會 validation fail。
2. **`reassign` 是否允許跨月**：**不允許**。新增驗證：`target_date` 必須與 `source_shift.schedule.month` 同月，否則 validation fail、DB 不變。需補 TDD slice：`target_date` 跨到不同月份會 validation fail。
3. **同一 `source_shift_id` 是否可同時存在多筆 pending 調班申請**：**擋下重複**。同一 `source_shift_id` 已有 `pending` 申請時，新申請 validation fail、DB 不變；`rejected`/`approved`（已核准後 source_shift 通常已改變狀態，不會再命中同一 shift）不算重複。需補 TDD slice：對已有 pending 申請的同一 source Shift 再次申請會 validation fail。
4. **核准調班是否需要目標同事同意**：**不需要**，維持 spec 原範圍——僅管理職審核，不新增同事確認流程或狀態（避免超出 Stories 13-15 的最小範圍，這點與 brief 原建議一致，不需另外裁示）。
5. **調班核准撞到固定公休/臨時公休或兼職整天班時是否也要 warning**：**套用所有既有 warning**。核准 `swap` 或 `reassign` 後，若結果 Shift 命中固定公休、已核准臨時公休、兼職整天班、或排班衝突，一律回傳對應 session `warning`（可與其他 warning 並列），跟 Phase 3 手動指派使用同一套邏輯與判斷函式，不要重新實作一份。需補 TDD slice：核准調班後若命中公休/整天班，也要能在 response 斷言到對應 warning。

## Ambiguities — Left to Worker (implementation detail, no observable business difference)

6. **ConflictPair schema**：使用 `employee_a_id` / `employee_b_id` normalized unordered pair，因為 spec 的排班衝突沒有方向性。
7. **ConflictPair 不做 update**：沿用 Phase 2 delete-only 模式；要修改 pair 就刪除重建。
8. **ShiftSwapRequest target employee 欄位**：不新增 `target_employee_id`；`target_shift_id` 已足以描述與同事互換的目標員工。
9. **Response 慣例**：成功使用 redirect/back，validation 使用 session errors，warning 使用 session `warning`，跟 Phase 3 保持一致。
