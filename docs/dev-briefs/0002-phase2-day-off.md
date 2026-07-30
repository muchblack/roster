# Phase 2 Dev Brief：固定公休與臨時公休

## Scope

本階段只實作 User Stories 7-12：

- 員工可自行設定固定公休（Recurring Day Off），支援兩種模式：
  - 每週固定星期幾
  - 每月固定日期
- 固定公休設定後立即生效，不需管理職審核。
- 員工可針對單一日期提出臨時公休（Ad-hoc Day Off）。
- 臨時公休狀態機：待審核、已核准、已拒絕。
- 臨時公休只有在管理職核准後才正式反映到班表；待審核與已拒絕都不能改動原本班次。

不做：Shift 指派 UI、調班、排班衝突、自動排班建議、班表發布、通知。

## Authoritative Terms

使用 `CONTEXT.md` 的詞彙：

- 固定公休（Recurring Day Off）
- 臨時公休（Ad-hoc Day Off）
- 班次（Shift）
- 員工類別（Staff Type）
- 管理職、正職、兼職

避免使用 `CONTEXT.md` 列出的替代詞，例如「請假」、「休假」、「排休」、「常態公休」、「請假申請」。

## Testing Seam

唯一測試 seam：Laravel Feature Test（HTTP 層）。

測試必須送出真實 HTTP request，走 Controller -> Service/Action（若有）-> Model -> DB。不要 mock 內部 service、repository 或 model method。斷言 HTTP response 與資料庫最終狀態。

## Data Model Expectations

實作者可依 Laravel 慣例命名 migration/model，但 Feature Test 應鎖定以下外部行為：

### `RecurringDayOffRule`

必要欄位：

- `id`
- `employee_id`
- `mode`：`weekly` 或 `monthly`
- `weekday`：每週固定星期幾使用；建議 `0-6` 或 `1-7`，需在歧義處先決定。
- `day_of_month`：每月固定日期使用，`1-31`
- `created_at`
- `updated_at`

約束：

- 同一筆 rule 只能是 weekly 或 monthly 其中一種。
- `weekly` 必須有 `weekday`，不得有 `day_of_month`。
- `monthly` 必須有 `day_of_month`，不得有 `weekday`。
- 員工只能管理自己的固定公休；管理職若需要代管，不在本階段範圍。

### `AdHocDayOffRequest`

必要欄位：

- `id`
- `employee_id`
- `date`
- `status`：`pending`、`approved`、`rejected`
- `reviewed_by_employee_id`：審核管理職；待審核時為 `null`
- `reviewed_at`：待審核時為 `null`
- `created_at`
- `updated_at`

約束：

- 建立時一律為 `pending`。
- 只有管理職可將 `pending` 改為 `approved` 或 `rejected`。
- 已核准或已拒絕的 request 不可再次審核。
- 員工只能建立自己的臨時公休。

## Route List

路由名稱可依 worker3 已建立的 Laravel/Inertia 慣例微調；HTTP method/path 行為需保持一致。

### `POST /day-offs/recurring`

角色：任何已登入員工（管理職、正職、兼職）都可呼叫，只能替自己建立。

Request：

```json
{
  "mode": "weekly",
  "weekday": 1
}
```

或：

```json
{
  "mode": "monthly",
  "day_of_month": 15
}
```

Validation：

- `mode` required，必須是 `weekly` 或 `monthly`
- `weekday` 在 `mode=weekly` 時 required、integer、有效星期範圍
- `weekday` 在 `mode=monthly` 時 prohibited
- `day_of_month` 在 `mode=monthly` 時 required、integer、between `1` and `31`
- `day_of_month` 在 `mode=weekly` 時 prohibited

Feature Test 斷言：

- 已登入員工送出 valid weekly request，response 為 redirect 或 `201`（依專案慣例擇一並固定）。
- DB 有一筆 `recurring_day_off_rules`，`employee_id` 是目前登入員工，`mode=weekly`，`weekday` 正確，`day_of_month=null`。
- 已登入員工送出 valid monthly request，DB 有 `mode=monthly`，`day_of_month` 正確，`weekday=null`。
- 未登入者呼叫會被導向登入或回 `401/403`（依專案 auth 慣例）。
- invalid payload 不寫入 DB，response 有 validation error。

### `POST /day-offs/ad-hoc`

角色：任何已登入員工（管理職、正職、兼職）都可呼叫，只能替自己建立。

Request：

```json
{
  "date": "2026-08-15"
}
```

Validation：

- `date` required、date、單一日期
- 是否允許過去日期：待 Emperor 決定；未決前建議先不加 `after_or_equal:today`，避免擅自縮小規格。

Feature Test 斷言：

- valid request 後 response 為 redirect 或 `201`（依專案慣例擇一並固定）。
- DB 有一筆 `ad_hoc_day_off_requests`，`employee_id` 是目前登入員工，`date` 正確，`status=pending`，`reviewed_by_employee_id=null`，`reviewed_at=null`。
- 若該日期已有原本班次，建立待審核臨時公休後，原本 `shifts` 資料完全不變。
- 未登入者呼叫會被導向登入或回 `401/403`。
- invalid payload 不寫入 DB，response 有 validation error。

### `POST /day-offs/ad-hoc/{id}/approve`

角色：管理職。

Validation/Authorization：

- `{id}` 必須存在。
- 呼叫者必須是管理職。
- request 必須是 `pending`。

Feature Test 斷言：

- 管理職核准 pending request 後，response 為 redirect 或 `200`（依專案慣例擇一並固定）。
- DB 中該 request 變為 `status=approved`，`reviewed_by_employee_id` 是目前管理職，`reviewed_at` 不為 `null`。
- 若該員工在該日期已有早班/晚班 `Shift`，核准後該日期該員工的班次會被移除或標記為不再有效；具體做法待 Phase 1 的 Shift 資料模型決定，但 Feature Test 必須斷言「員工班表不再顯示該日期班次」。
- 非管理職呼叫回 `403`，request 與 `shifts` 不變。
- 已核准或已拒絕 request 再次 approve 回 validation/HTTP error，request 與 `shifts` 不變。

### `POST /day-offs/ad-hoc/{id}/reject`

角色：管理職。

Validation/Authorization：

- `{id}` 必須存在。
- 呼叫者必須是管理職。
- request 必須是 `pending`。

Feature Test 斷言：

- 管理職拒絕 pending request 後，response 為 redirect 或 `200`（依專案慣例擇一並固定）。
- DB 中該 request 變為 `status=rejected`，`reviewed_by_employee_id` 是目前管理職，`reviewed_at` 不為 `null`。
- 若該員工在該日期已有早班/晚班 `Shift`，拒絕後原本 `shifts` 資料完全不變。
- 非管理職呼叫回 `403`，request 與 `shifts` 不變。
- 已核准或已拒絕 request 再次 reject 回 validation/HTTP error，request 與 `shifts` 不變。

## TDD Slice Plan

每一步都先寫一個 Feature Test 看它 RED，再用最小實作讓它 GREEN。

1. `POST /day-offs/recurring`：未登入者不可建立固定公休。
2. `POST /day-offs/recurring`：員工可建立 weekly 固定公休，DB 寫入自己的 `employee_id`。
3. `POST /day-offs/recurring`：員工可建立 monthly 固定公休，DB 寫入自己的 `employee_id`。
4. `POST /day-offs/recurring`：weekly 缺 `weekday` 或帶 `day_of_month` 會 validation fail 且 DB 不變。
5. `POST /day-offs/recurring`：monthly 缺 `day_of_month` 或帶 `weekday` 會 validation fail 且 DB 不變。
6. `POST /day-offs/ad-hoc`：未登入者不可建立臨時公休。
7. `POST /day-offs/ad-hoc`：員工可建立單一日期臨時公休，狀態為 `pending`。
8. `POST /day-offs/ad-hoc`：invalid date 會 validation fail 且 DB 不變。
9. `POST /day-offs/ad-hoc`：建立 pending request 不會改動該日原本班次。
10. `POST /day-offs/ad-hoc/{id}/approve`：非管理職不可核准，request 與班次不變。
11. `POST /day-offs/ad-hoc/{id}/approve`：管理職可核准 pending request，寫入 `approved`、審核人與審核時間。
12. `POST /day-offs/ad-hoc/{id}/approve`：核准後該員工該日期班次不再出現在員工班表。
13. `POST /day-offs/ad-hoc/{id}/approve`：已審核 request 不可再次核准。
14. `POST /day-offs/ad-hoc/{id}/reject`：非管理職不可拒絕，request 與班次不變。
15. `POST /day-offs/ad-hoc/{id}/reject`：管理職可拒絕 pending request，寫入 `rejected`、審核人與審核時間。
16. `POST /day-offs/ad-hoc/{id}/reject`：拒絕後該員工該日期原本班次維持不變。
17. `POST /day-offs/ad-hoc/{id}/reject`：已審核 request 不可再次拒絕。

## Acceptance Checklist

- 所有新測試都是 HTTP Feature Test。
- 沒有 mock 內部 service/repository/model。
- 固定公休可由員工自行建立，且不需要審核狀態。
- 臨時公休建立時只產生 pending request，不改班次。
- 臨時公休只有管理職可審核。
- 核准臨時公休才會使該日期員工班表不再顯示原本班次。
- 拒絕臨時公休不改原本班次。
- 沒有加入調班、排班衝突、自動排班建議或通知功能。

## Ambiguities — Resolved by Emperor (2026-07-30)

1. **每月固定日期遇短月份**（例：設 31 號，遇到 2/4/6/9/11 月）：**套用到當月最後一天**。Feature Test 必須涵蓋「設定 31 號，2 月產生的公休日為 2/28（或閏年 2/29）」這個 slice。
2. **固定公休是否可刪除**：**加入刪除路由**（例如 `DELETE /day-offs/recurring/{id}`），**不做修改（update）**。要更正規則就刪除重建。刪除路由的角色/驗證（僅限本人刪除自己的規則）比照本 brief 既有的建立路由慣例，需補一組 TDD slice：未登入/非本人不可刪除、本人可刪除且 DB 該筆消失。
3. **臨時公休日期限制**：**只允許今天（含）以後**的日期，過去日期一律 validation fail。新增 validation 規則 `after_or_equal:today`，並補一組 TDD slice 涵蓋過去日期會 fail。
4. **同一員工同一天重複臨時公休申請**：**若已有 `pending` 或 `approved` 的申請則擋下**新申請（validation fail，不寫入 DB）；`rejected` 不算重複，允許再次申請。需補一組 TDD slice。

## Ambiguities — Left to Worker (implementation detail, no observable business difference)

5. `weekday` 編碼：統一用 **ISO-8601（1=Monday ... 7=Sunday）**，對應 PHP `date('N')` / Carbon `dayOfWeekIso`，避免 `Sunday=0` 造成的混淆。內部編碼選擇不影響對外行為，worker 依此實作即可，不需另外請示。
6. 固定公休是否允許同一員工建立多筆同模式重複 rule（例如兩筆 weekly Monday）：**允許**，不加唯一索引/擋重複驗證。這是 Phase 2 的最小範圍；重複規則頂多是冗餘設定，不會造成錯誤或衝突，之後若真的造成困擾再補擋。
7. 核准臨時公休後 `Shift` 的具體資料策略（刪除/軟刪除/標記取消）：由 worker 依 Phase 1 的 Shift 資料模型決定，Feature Test 只鎖定外部行為（員工班表不再顯示該日期班次），內部策略不是需要 Emperor 裁示的商業規則。
8. Response 慣例（Inertia redirect vs JSON status code、validation error shape）：跟隨 worker3 在 Phase 1 已建立的專案慣例，同一專案內保持一致即可，不需另外請示。
