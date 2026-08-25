# Roster（排班系統）

內部排班系統，服務單一店面/地點。管理正職、兼職、管理職人員的班表，支援固定與臨時請假、調班申請、人員互斥排班限制，以及加權評分的自動排班建議。

技術基底：Laravel 13 + Inertia.js（Vue 3 SSR）+ MariaDB，單一 repo 涵蓋前後端，不另建獨立 API 層（詳見 [ADR-0002](docs/adr/0002-inertia-for-ssr-vue.md)）。

## 功能一覽

- **登入／登出**：不開放自行註冊，帳號只能由管理職建立。
- **員工管理**：建立員工帳號並指定類別（管理職／正職／兼職）。
- **班表管理**（管理職）：以行事曆檢視指派/移除早晚班班次、一鍵清除整月草稿班次、發布班表、匯出 CSV、自動排班建議、本月每人排班次數統計。
- **我的班表**：行事曆檢視全員班表（自己的班次會高亮），可提出調班／改派申請、臨時請假申請。
- **固定請假**：週期性請假規則（每週固定星期幾／每月固定日期），設定後直接生效不需審核。
- **臨時請假／調班申請審核**：管理職審核通過後才正式反映到班表。
- **排班衝突提醒**：設定不可同時排班的人員組合，儲存時軟性警示、可覆蓋。
- **自動排班建議**：依請假、調班、排班衝突、最低出勤人數、公平分配、每人每月最低工作班次等加權評分產生初稿班表，沒有不可破的硬性下限（詳見 [ADR-0001](docs/adr/0001-auto-schedule-weighted-objectives.md)）。

完整詞彙定義（例如「公休」與「請假」的差異）見 [CONTEXT.md](CONTEXT.md)；需求全貌見 [docs/spec/0001-mvp-scheduling.md](docs/spec/0001-mvp-scheduling.md)；各階段開發紀錄見 [docs/dev-briefs/](docs/dev-briefs/)、架構決策見 [docs/adr/](docs/adr/)。

開發文件的權威版本在 [Linear roster project](https://linear.app/vincentlinear/project/roster-8e293d571141)；`docs/` 底下的檔案為歷史備份，內容若與 Linear 不一致以 Linear 為準。

## 開發環境

PHP/Composer 於 `php-fpm` Podman 容器內執行，Node.js 直接在 host 執行（不需要容器）。

```bash
# 後端（容器內）
podman exec -w /var/www/html/my/roster php-fpm composer install
podman exec -w /var/www/html/my/roster php-fpm php artisan migrate
podman exec -w /var/www/html/my/roster php-fpm php artisan db:seed   # 建立預設管理職帳號

# 前端（host 直接執行）
npm install
npm run dev
```

## 預設帳號

執行 seeder 後會建立一個管理職員工帳號：

- Email：`manager@example.com`
- Password：`password`

亦可用 `php artisan employees:create-manager` 指令建立／重設管理職帳號（`--name`、`--email`、`--password` 可自訂，不帶參數時採用上述預設值）。

## 測試

唯一測試 seam 為 Laravel Feature Test（HTTP 層），不 mock 內部 Service／Model。前端目前無自動化測試（無測試框架），以人工瀏覽器驗證為主。

```bash
podman exec -w /var/www/html/my/roster php-fpm php artisan test
```
