# Phase 3 Dev Brief：班次指派與班表發布

## Scope

本階段只實作 User Stories 4, 5, 6, 23, 24, 25, 26：

- 管理職可針對某一天的早班或晚班指派員工。
- 管理職可移除某一天某一班次中的指定員工。
- 管理職或正職員工可被排進同一天早班與晚班（整天）。
- 兼職員工被排進同一天早班與晚班時，系統回傳軟性提醒，但不阻擋儲存。
- 班表以月為班表週期，狀態為草稿或已發布。
- 草稿班表僅管理職可見。
- 發布後，員工可透過 `/my-schedule` 看到自己的已發布班表。
- 管理職以整月為單位發布班表。

不做：固定公休 UI、臨時公休 UI、調班、排班衝突、ConflictPair、自動排班建議、匯出、通知、計薪或出勤時數統計。

## Authoritative Terms

使用 `CONTEXT.md` 的詞彙：

- 班次（Shift）
- 員工類別（Staff Type）
- 管理職、正職、兼職
- 班表狀態（Schedule Status）
- 班表週期（Schedule Cycle）
- 公休（Day Off）
- 固定公休（Recurring Day Off）
- 臨時公休（Ad-hoc Day Off）
- 排班衝突（Scheduling Conflict）

避免使用 `CONTEXT.md` 列出的替代詞，例如「時段」、「班別」、「職務」、「職等」、「休假」、「請假」、「班表版本」、「排班週期」、「班表區間」。

## Testing Seam

唯一測試 seam：Laravel Feature Test（HTTP 層）。

測試必須送出真實 HTTP request，走 route closure -> Model -> DB。不要 mock 內部 service、repository 或 model method。斷言 HTTP response、Inertia props/session data 與資料庫最終狀態。

延續 Phase 1/2 慣例：

- route 寫在 `routes/web.php`，先用 closure，不新增 controller/service，除非實作時重複已經明顯惡化。
- 管理職授權以 `employee_type === 'manager'` 判斷。
- 非管理職用 `abort_unless(..., 403)` 或等價 `abort(403)`。
- 成功寫入後優先 `return back()`。
- validation 失敗走 Laravel session validation errors。

## Data Model Expectations

### `Schedule`

必要欄位：

- `id`
- `month`：月分識別，建議存該月第一天日期，例如 `2026-08-01`
- `status`：`draft` 或 `published`
- `published_at`：草稿時為 `null`
- `created_at`
- `updated_at`

約束：

- `month` 唯一。
- 新增班次時，若該月沒有 `Schedule`，自動建立 `draft` schedule。
- 發布是整月狀態轉換，不是單一班次狀態。

### `Shift`

必要欄位：

- `id`
- `schedule_id`
- `employee_id`
- `date`
- `slot`：`morning` 或 `evening`
- `created_at`
- `updated_at`

約束：

- `date` 必須落在所屬 `Schedule.month` 的同一月份。
- 同一員工同一天可有 0-2 筆 Shift：早班一筆、晚班一筆。
- 同一員工同一天同一班次不可重複指派。
- 同一天同一班次可指派多名員工，因規格尚未定義人數上限。

## Route List

### `GET /schedules/{month}`

角色：管理職。

用途：管理職查看某月草稿或已發布班表，供 Feature Test 驗證草稿僅管理職可見。

Path：

- `{month}` 建議使用 `YYYY-MM`，例如 `/schedules/2026-08`

Validation/Authorization：

- `{month}` required，格式必須是 `YYYY-MM`
- 呼叫者必須登入且為管理職

Feature Test 斷言：

- 管理職可取得 200，response 是 Inertia page 或 JSON/HTML，依現有專案慣例固定。
- response 包含該月 `schedule.status` 與 shifts 資料。
- 非管理職呼叫回 `403`。
- 未登入呼叫導向 `/login`。

### `POST /schedules/{month}/shifts`

角色：管理職。

用途：指派某員工到某日期某一班次。

Request：

```json
{
  "date": "2026-08-15",
  "slot": "morning",
  "employee_id": 2
}
```

Validation/Authorization：

- `{month}` required，格式必須是 `YYYY-MM`
- 呼叫者必須登入且為管理職
- `date` required、date，且必須落在 `{month}` 內
- `slot` required，必須是 `morning` 或 `evening`
- `employee_id` required，必須存在於 `employees.id`
- 同一員工同一天同一班次重複指派 validation fail，不新增 DB row

Feature Test 斷言：

- 未登入呼叫導向 `/login`，DB 不變。
- 非管理職呼叫回 `403`，DB 不變。
- 管理職 valid request：
  - 若該月沒有 `schedules` row，DB 建立一筆 `month=YYYY-MM-01`、`status=draft` 的 `Schedule`。
  - DB 建立一筆 `shifts`，`schedule_id` 指向該月 schedule，`employee_id`、`date`、`slot` 正確。
  - response redirect。
- 指派同一員工到同一天另一班次：
  - 若員工類別為 `manager` 或 `full_time`，成功建立第二筆 Shift，不回傳軟性提醒。
  - 若員工類別為 `part_time`，仍成功建立第二筆 Shift，但 response 必須帶有可測的軟性提醒，例如 session key `warning`，內容指出兼職整天班需注意。
- 若 request invalid，response 有 validation error，DB 不變。

### `DELETE /schedules/{month}/shifts/{shift}`

角色：管理職。

用途：從某月班表移除一筆 Shift。

Validation/Authorization：

- `{month}` required，格式必須是 `YYYY-MM`
- `{shift}` 必須存在
- 呼叫者必須登入且為管理職
- `{shift}` 必須屬於 `{month}` 對應 schedule，否則回 `404` 或 `403`，實作時擇一並在測試固定

Feature Test 斷言：

- 管理職可刪除該月 shift，response redirect，DB 中該 `shifts.id` 消失。
- 非管理職回 `403`，DB 不變。
- 未登入導向 `/login`，DB 不變。

### `POST /schedules/{month}/publish`

角色：管理職。

用途：發布整月班表。

Validation/Authorization：

- `{month}` required，格式必須是 `YYYY-MM`
- 呼叫者必須登入且為管理職
- 該月 `Schedule` 必須存在；不存在時回 `404` 或 validation error，實作時擇一並在測試固定

Feature Test 斷言：

- 管理職發布 draft schedule 後，response redirect。
- DB 中該 schedule 變為 `status=published`，`published_at` 不為 `null`。
- 非管理職回 `403`，schedule 維持 `draft`。
- 未登入導向 `/login`，schedule 維持 `draft`。
- 重複發布 published schedule：冪等成功，response redirect，schedule 維持 `published`，`published_at` 保持原值不變（Emperor 已裁示，見 Ambiguities）。

### `GET /my-schedule`

角色：任何已登入員工。

用途：員工查看自己的已發布班表。Phase 1 placeholder 需在本階段改成讀取真實 `Shift`。

Validation/Authorization：

- 呼叫者必須登入。
- 可接受 optional `month=YYYY-MM` query；若未提供，預設使用目前月份（Emperor 已裁示，見 Ambiguities）。
- 適用於 `published` 與已編輯過的 `published` schedule：一律讀取當下最新的 Shift 資料，不快取發布當下的快照（Emperor 已裁示，見 Ambiguities 第 1 項）。

Feature Test 斷言：

- 未登入導向 `/login`。
- 若該月沒有 schedule，或 schedule 為 `draft`，response 200 且不包含任何 Shift，顯示既有 placeholder `尚無已發布班表` 或等價 empty state。
- 若該月 schedule 為 `published`，response 200 且只包含目前登入員工自己的 Shift。
- 員工看不到其他員工的 Shift。
- 管理職作為員工查看 `/my-schedule` 時，同樣只看自己的已發布 Shift，不是管理職總覽。

## TDD Slice Plan

每一步都先寫一個 Feature Test 看它 RED，再用最小實作讓它 GREEN。

1. `POST /schedules/{month}/shifts`：未登入者不可指派 Shift。
2. `POST /schedules/{month}/shifts`：非管理職不可指派 Shift。
3. `POST /schedules/{month}/shifts`：管理職可指派員工到某日期早班，並自動建立 draft Schedule。
4. `POST /schedules/{month}/shifts`：管理職可指派員工到某日期晚班。
5. `POST /schedules/{month}/shifts`：`date` 不在 `{month}` 內會 validation fail 且 DB 不變。
6. `POST /schedules/{month}/shifts`：invalid `slot` 或不存在的 `employee_id` 會 validation fail 且 DB 不變。
7. `POST /schedules/{month}/shifts`：同一員工同一天同一班次不可重複指派。
8. `POST /schedules/{month}/shifts`：管理職員工可被排進同一天早班與晚班，無 warning。
9. `POST /schedules/{month}/shifts`：正職員工可被排進同一天早班與晚班，無 warning。
10. `POST /schedules/{month}/shifts`：兼職員工被排進同一天早班與晚班時，第二筆 Shift 仍成功寫入，response 帶軟性提醒。
11. `DELETE /schedules/{month}/shifts/{shift}`：未登入者不可移除 Shift。
12. `DELETE /schedules/{month}/shifts/{shift}`：非管理職不可移除 Shift。
13. `DELETE /schedules/{month}/shifts/{shift}`：管理職可移除該月 Shift，DB 該筆消失。
14. `GET /schedules/{month}`：未登入者不可查看管理職班表。
15. `GET /schedules/{month}`：非管理職不可查看草稿班表。
16. `GET /schedules/{month}`：管理職可查看 draft schedule 與 shifts。
17. `GET /my-schedule`：未登入者不可查看自己的班表。
18. `GET /my-schedule`：員工看不到 draft schedule 中自己的 Shift，仍看到 empty state。
19. `POST /schedules/{month}/publish`：未登入者不可發布 Schedule。
20. `POST /schedules/{month}/publish`：非管理職不可發布 Schedule。
21. `POST /schedules/{month}/publish`：管理職可發布整月 Schedule，DB 變為 `published` 並寫入 `published_at`。
22. `GET /my-schedule`：員工可看到 published schedule 中自己的 Shift。
23. `GET /my-schedule`：員工看不到 published schedule 中其他員工的 Shift。
24. `GET /my-schedule`：管理職作為員工只看到自己的 published Shift，不看到全店 Shift。
25. `POST /schedules/{month}/publish`：重複發布 published schedule 冪等成功，`published_at` 不變。
26. `POST /schedules/{month}/shifts` / `DELETE /schedules/{month}/shifts/{shift}`：對已 `published` 的 schedule 一樣可以新增/移除 Shift，且 `/my-schedule` 立即反映最新結果。
27. `POST /schedules/{month}/shifts`：指派對象在該日期有固定公休或已核准臨時公休命中時，Shift 仍成功寫入，response 帶軟性警示；無公休命中則不帶警示。
28. `POST /day-offs/ad-hoc/{id}/approve`：核准前該員工該日期已有 Shift → 核准後該員工該日期所有 Shift 被刪除，`/my-schedule` 不再顯示。
29. `POST /schedules/{month}/publish`：空月份（沒有任何 Shift）一樣可以成功發布。

## Acceptance Checklist

- 所有新測試都是 HTTP Feature Test。
- 沒有 mock 內部 service/repository/model。
- 只新增 `Schedule` 與 `Shift` 相關行為。
- 管理職才能建立、移除、查看管理職班表、發布 Schedule。
- Shift 以 date + morning/evening 為最小單位。
- 同一員工同一天可有早班與晚班兩筆 Shift。
- 兼職整天班只回傳軟性提醒，不阻擋儲存。
- Schedule 預設為 `draft`。
- Draft schedule 不會出現在員工 `/my-schedule`。
- Published schedule 會出現在員工 `/my-schedule`，且只顯示該員工自己的 Shift。
- 不加入 ShiftSwapRequest、ConflictPair、自動排班建議、匯出、通知或計薪功能。

## Ambiguities — Resolved by Emperor (2026-07-30)

1. **發布後是否允許管理職編輯 Shift**：**允許**。`POST /schedules/{month}/shifts` 與 `DELETE /schedules/{month}/shifts/{shift}` 對 `published` 狀態的 schedule 一樣正常運作，不因發布而鎖定。員工端 `/my-schedule` 反映的是即時最新狀態，不是發布當下的快照。需補一組 TDD slice：published schedule 仍可新增/移除 Shift，且 `/my-schedule` 立即反映。
2. **重複發布 published Schedule**：**冪等成功**。再次呼叫 `POST /schedules/{month}/publish` 時，schedule 維持 `published`，`published_at` 保持原值不變（不覆寫成新時間），response 正常 redirect，不視為錯誤。
3. **`/my-schedule` 預設月份**：未帶 `month` query 時，預設**目前月份**（伺服器當下日期所在月份）。
4. **手動指派是否要檢查公休**：**軟性警示，不阻擋**，沿用兼職整天班的既有模式（同一套 warning 機制／同一個 response 慣例，可合併或並列多筆警示）。指派對象若在該日期有固定公休命中或已核准的臨時公休，仍成功寫入 Shift，但 response 需帶可測的警示內容。需補 TDD slice：對有固定公休/已核准臨時公休的日期手動指派 Shift 成功寫入且帶警示；對照組（無公休）不帶警示。

## Ambiguities — Left to Worker (implementation detail, no observable business difference or already covered by Phase 3's own conventions)

5. **`GET /schedules/{month}` response 形狀**：跟隨 Inertia page 慣例（同 Phase 1/2 的 `Inertia::render`），Feature Test 斷言 props 內容即可，不需另外請示。
6. **兼職整天班 warning 的傳遞方式**：用 redirect session `warning`（或等價機制），並比照本次「手動指派 vs 公休」的警示採用同一套傳遞方式，兩者合併使用同一個 warning 通道即可，不需分開設計。
7. **Phase 2 臨時公休核准後如何影響既有 Shift**：現在 Shift 已存在，`POST /day-offs/ad-hoc/{id}/approve` 核准時，必須把該員工在該日期的所有 Shift **硬刪除**（與下一項的 Shift 移除策略一致），確保 `/my-schedule` 不再顯示。這是 Phase 3 需要補上的整合行為，寫在 Phase 2 route 的變更中，而非新開 route；需補 TDD slice 涵蓋「核准前有 Shift → 核准後 Shift 消失、`/my-schedule` 不再顯示」。
8. **Schedule 是否可沒有 Shift 就發布**：**允許**，空班表（沒有任何 Shift 的月份）一樣可以正常發布，不加特殊擋檢查，維持流程單純。
9. **`month` path 格式**：維持本 brief 建議的 `YYYY-MM`，DB 存 `YYYY-MM-01`。
10. **Shift 移除策略**：維持本 brief 建議的 **hard delete**，spec 未要求出勤/計薪審計軌跡（明確 Out of Scope），不需要 soft delete 或取消欄位。
