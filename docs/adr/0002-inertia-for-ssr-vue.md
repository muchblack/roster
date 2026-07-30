# 前端 SSR 整合方案採用 Inertia.js

系統需要 Laravel + Vue.js 並支援 SSR，但 Laravel 生態裡至少有三種做法：Inertia.js、Nuxt.js 獨立前端搭配 Laravel API、或 Blade + Vue 局部嵌入。我們選擇 Inertia.js（搭配 `@inertiajs/server` 提供 SSR），因為這是 Laravel 官方主推的整合方案，後端路由直接回傳 Vue 頁面組件，單一 repo 即可涵蓋前後端，不需要另外維護一套獨立的 API 層、CORS 設定與跨服務的身分驗證機制——對這套中小型內部排班系統而言，開發與部署成本最低。

## Consequences

- 前後端共用同一個 Laravel 專案與部署流程，沒有獨立的前端 repo/service。
- 未來若要把前端拆成獨立服務（例如給行動 App 共用同一組 API），需要額外補建 API 層，屬於已知的技術替換成本。
