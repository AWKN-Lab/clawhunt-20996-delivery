# ENV.md
- 后端：PHP 8.2+、Composer、Laravel 11（framework 锁定 v11.57.2）、SQLite。setup.sh 还需要 python3（改骨架配置）与 Node 18+（前端/verifier）。
- PHP 扩展（Ubuntu）：`sudo apt-get install -y php-cli php-mbstring php-xml php-curl php-zip php-bcmath php-intl php-sqlite3`（Laravel 11 + SQLite 所需，裸环境先装再跑 setup.sh）。
- 磁盘：setup 构建目录约 70MB、前端 node_modules 约 40MB；/tmp 等小临时盘请预留至少 300MB 且不要三单并行构建，空间不足 composer 解压会失败。
- 启动：cd solution && bash setup.sh（拉 Laravel 11 骨架脚手架，依赖按包内 composer.lock 用 composer install 安装，不浮动 update；迁移、种子、跑测试）。重跑 setup 会 migrate:fresh 清空并重建本地演示库。
- 服务：cd solution/build/backend && php artisan serve --port=8001，API 前缀 http://127.0.0.1:8001/api
- 前端：Node 18+、Vue 3、Vite。cd solution/frontend && npm ci && npm run dev（代理 /api 到 127.0.0.1:8001）；生产构建 npm run build。
- 鉴权：POST /api/auth/login 登录后请求头带 Authorization: Bearer <token>；同邮箱 10 分钟失败满 5 次返回 429。演示账号见 demand.md（密码 demo1234，仅本地演示，生产须改密并删除演示账号）。
- 归属：customer 只看/操作自己名下预订（owner_user_id），他人预订 404；staff/admin 全量。
- 黑盒验证：setup 后在交付根目录运行 node verifier/verify.mjs solution（自起服务打真实 API，含权限、归属 IDOR、排序分页、限流探针、staff 新建/取消 403）；workspace 模式同样真起 workspace/build 服务跑同一套检查，如实报告通过/失败数，败项为 DomainService 的 E_TODO 缺口预期。
- 深度实证：node verifier/probe.mjs（种子连跑两次、并发争抢、边界拒绝、token 哈希与审计、分页末页/越界）；界面实证：前端 build 后 node verifier/ui-probe.mjs（店员新建禁用、44px 触控、双端截图，需本机 Chromium 或 CHROME_BIN）。

## 接口表
| 方法 | 路径 | 说明 | 权限 |
|---|---|---|---|
| POST | /api/auth/login | 邮箱+密码登录，返回 Bearer token 与服务端角色 | 公开 |
| GET | /api/auth/me | 当前账号 | 登录 |
| POST | /api/auth/logout | 注销 token | 登录 |
| GET | /api/calendar?date= | 房态日历 | 登录 |
| GET | /api/pets / /rooms / /feedings | 宠物/房间/喂养列表（分页） | 登录 |
| GET | /api/bookings?status=&per_page=&page=&sort=&dir= | 订单列表（customer 只含自己） | 登录 |
| GET | /api/bookings/{id} | 订单详情（customer 他人预订 404） | 登录 |
| POST | /api/bookings | 新建预订 {pet_id,room_id,checkin_date,checkout_date} | customer/admin（staff 403） |
| POST | /api/bookings/{id}/checkin | 入住登记 | staff/admin |
| POST | /api/bookings/{id}/cancel | 取消预订（customer 仅本人） | customer/admin（staff 403） |
| POST | /api/bookings/{id}/feeding | 喂养打卡 {meal,grams} | staff/admin |
| POST | /api/bookings/{id}/photo | 照片日志 {path,note} | staff/admin |
| POST | /api/bookings/{id}/extend | 续住 {nights} | staff/admin |
| POST | /api/bookings/{id}/checkout | 离店结算 | staff/admin |
