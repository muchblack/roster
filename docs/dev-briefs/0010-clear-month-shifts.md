# Dev Brief 0010：清除整月班次

## 背景

管理職在 `/schedules/{month}` 目前只能一筆一筆移除班次（`DELETE /schedules/{month}/shifts/{shift}`），或用自動排班建議疊加。Emperor 要求新增「一次清空整個月份所有班次」的功能，因為是破壞性動作，送出前要有確認提示視窗。

已裁示：**只允許清除草稿月份**，已發布的月份不可清除——比照 Phase 3「發布後仍可編輯」與 Phase 5「自動排班建議只能用於草稿」兩條既有規則之間，這次選擇跟自動排班建議一致（因為清除整月比單筆編輯破壞性更高，且已發布月份的班表對員工來說是「正式版本」，一次清空會讓員工端瞬間變成空白，不應該用一個按鈕就做到）。

## Scope

### 後端：新路由 `DELETE /schedules/{month}/shifts`

- 角色：管理職。
- 路徑格式與既有 `/schedules/{month}/...` 系列路由一致，`{month}` 為 `YYYY-MM`。
- 驗證流程比照既有 `POST /schedules/{month}/auto-suggest` 的寫法慣例：`Validator::make` 驗證 `month` 格式，`->after()` 檢查該月 `Schedule` 是否為 `published`，若是則加入 `schedule` 這個既有 error key（沿用 auto-suggest 已經在用的同一個 key，不新開 key），訊息「已發布班表不可清除，請重新確認。」。
- 若月份格式正確且非 published：找到（或用既有 `firstOrCreate` 慣例建立）該月 `Schedule`，把底下所有 `Shift` 全部刪除（`$schedule->shifts()->delete()`），`Schedule` 本身這筆 row 不刪除，狀態維持 `draft`。
- 若該月本來就沒有 `Schedule`／沒有任何 `Shift`：視為 no-op 成功，不報錯（worker 自行決定要不要因此連 `Schedule` 都不建立，純粹沒有可清除的東西時就直接 `return back()`，這是實作細節不影響外部驗收）。
- 只刪除 `Shift`，不影響其他資料（`RecurringDayOffRule`、`AdHocDayOffRequest`、`ShiftSwapRequest`、`ConflictPair` 都不動）。

### 前端：`Schedule.vue` 新增「清除本月班次」按鈕

- 位置：導覽列（跟既有「發布」「匯出 CSV」同一排）。
- 只在**草稿**月份顯示（`v-if="!isPublished"`，跟「發布」按鈕同樣的顯示條件），已發布月份完全不出現這個按鈕——這是第一道防線，正常操作路徑不會打到後端的 422。
- 樣式跟既有「移除」按鈕一樣用警示色（紅色文字或紅色邊框），跟「發布」的黑底白字區隔開，讓使用者一眼看出這是破壞性動作。
- 點擊後**先跳出確認視窗**，內容明確告知「即將清除整月所有班次，此動作無法復原」。用瀏覽器原生 `window.confirm(...)` 即可，不需要客製化 modal 元件（延續全專案「不加新 UI 元件庫」的慣例）。
- 使用者確認後才呼叫 `router.delete('/schedules/{month}/shifts')`（沿用既有 `removeShift`／`publish` 的呼叫風格，不用 `useForm`，因為沒有表單欄位）；取消則什麼都不做，不送出任何請求。

## Authoritative Terms

沿用 `CONTEXT.md` 既有詞彙：`班次（Shift）`、`班表狀態（Schedule Status）`。不新增詞彙。

## Testing Seam

唯一測試 seam：Laravel Feature Test（HTTP 層），延續全專案慣例。

前端確認視窗與按鈕顯示邏輯無自動化測試（延續既有前端 TDD 例外慣例），改用手動瀏覽器驗證。

## TDD Slice Plan

每一步都先寫一個 Feature Test 看它 RED，再用最小實作讓它 GREEN。

1. `DELETE /schedules/{month}/shifts`：未登入者導向 `/login`，資料不變。
2. `DELETE /schedules/{month}/shifts`：非管理職回 `403`，資料不變。
3. `DELETE /schedules/{month}/shifts`：管理職可清除草稿月份的所有班次，該月 `Shift` 歸零，`Schedule` 這筆 row 仍存在且狀態維持 `draft`。
4. `DELETE /schedules/{month}/shifts`：只清除目標月份，不影響其他月份的既有班次（fixture 需要建立兩個月份的班次，驗證另一個月份完全不受影響）。
5. `DELETE /schedules/{month}/shifts`：對已發布月份呼叫時 validation fail（`schedule` error key），該月班次完全不變。
6. `DELETE /schedules/{month}/shifts`：對沒有任何班次/沒有 `Schedule` 的月份呼叫時成功（no-op），不噴錯誤。

## Acceptance Checklist

- 新路由 `DELETE /schedules/{month}/shifts` 只有管理職能呼叫。
- 只能清除草稿月份，已發布月份擋下且資料不變。
- 清除只刪 `Shift`，`Schedule` row 保留、狀態維持 `draft`，不影響其他月份或其他資料表。
- `Schedule.vue` 新增「清除本月班次」按鈕，只在草稿月份顯示，樣式與既有破壞性動作（移除）一致用警示色。
- 點擊後必須先跳出確認視窗，取消不送出請求，確認才真正呼叫後端。
- 沒有引入新的 npm 依賴或 UI 元件庫。
- 既有全部測試維持綠燈。

## Ambiguities — Resolved by Emperor（2026-08-05）

1. **已發布月份是否允許清除**：**不允許**，只限草稿月份，理由見上方背景說明。

## Ambiguities — Left to Worker

1. **沒有 `Schedule`／沒有 `Shift` 時是否要順便建立 `Schedule` row**：不影響外部驗收行為，worker 自行決定（建立空 draft schedule 或什麼都不做皆可）。
2. **確認視窗的確切文字**：worker 自行決定，只要清楚傳達「即將清除整月班次、無法復原」即可。
3. **清除按鈕的確切顏色/樣式**：worker 自行決定，只要跟「發布」（主要動作）視覺上區隔開、傳達警示意味即可。
4. **清除失敗（例如已發布，理論上不會發生因為按鈕已隱藏）時前端要不要額外顯示錯誤訊息**：不要求，比照既有 `publish`／`removeShift` 沒有額外錯誤處理 UI 的慣例即可，後端驗證是防禦性的最後一道防線，不是主要互動路徑。
