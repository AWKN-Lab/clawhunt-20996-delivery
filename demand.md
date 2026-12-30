# demand.md 任务说明：宠物寄养房态与喂养记录（Laravel + Vue 跨端适配 · 专家）

请完成宠物寄养房态与喂养记录系统，桌面端与移动端共用一套 Laravel API，Vue 前端按视口宽度切换布局（桌面双栏表格，移动单栏卡片，触控目标不小于 44px）。
数据规模：宠物 150 只、寄养间 40 间、订单 190 笔、喂养记录 760 条。种子以运行日为基准生成相对日期，可重复导入且业务一致。
金额单位为分（整数）；整数参数严格校验，小数与非数字字符串返回 E_RANGE，不做强转。
列表支持分页（page/per_page）、状态筛选与排序（sort 白名单 id/checkin_date/total_cents + dir asc/desc），前端有排序、每页条数与上一页/下一页控件真接 API；详情展示关联记录。

## 鉴权（真鉴权，非角色自报）
登录 POST /api/auth/login 校验邮箱密码后发随机 Bearer token，库中只存 token 的 sha256 哈希，角色绑定服务端账号记录。
X-Role 等自报请求头一律忽略。未登录访问受保护端点返回 401，角色不符返回 403，两种情况与已授权写操作都写审计日志。
staff 入住/喂养/照片/续住/结算；customer 新建预订/取消；admin 全部。全部业务端点须登录。
归属校验：预订带 owner_user_id（创建者即归属，种子预订在两位客户间轮流归属）；customer 只能看/取消自己名下预订，他人预订返回 404（防枚举）并写审计，列表与喂养列表只含自己；staff/admin 全量。
登录限流：同邮箱 10 分钟内失败满 5 次后返回 429 E_RATE_LIMIT。
演示账号（仅本地演示，密码 demo1234，生产须改密并删除演示账号）：staff@demo.local（店员）、customer@demo.local（客户小李）、customer2@demo.local（客户小王）、admin@demo.local（管理员）。

## 状态表
| 当前状态 | 进入条件 | 退出动作 | 下一状态 |
|---|---|---|---|
| reserved | 预订 | 入住登记/取消 | checked_in/cancelled |
| checked_in | 入住中 | 离店结算 | checked_out |

非法跳转返回 E_STATE；容量冲突 E_CAPACITY；参数超限 E_RANGE；不存在 E404；未登录 401；无权 403。

## 初始 workspace 缺口标注
workspace/ 与 solution/ 共用鉴权、路由、迁移、种子与前端界面；缺口只有两处：
backend/app/Services/DomainService.php 为空实现（返回 E_TODO），frontend/src/lib/domain.js 仅留空状态表。
补齐这两处即可达到 solution/ 行为。接口表见 ENV.md。

## 需求编号（六项核心功能）
## D1 房态日历
GET /api/calendar?date= 返回每间房 capacity/used/free，一条聚合查询计算。前端在此之上做未来 7 日占用热力条（逐日调用本接口）与状态分布、占用率 KPI，专家档信息密度高于单日房态表。

## D2 入住登记
POST /api/bookings 新建预订（未来日期、逐晚容量校验）；POST /{id}/checkin 入住（状态、寄养期未结束、逐晚容量三校验，事务行锁）；POST /{id}/cancel 取消 reserved 预订。

## D3 喂养打卡
POST /{id}/feeding：仅 checked_in，餐次四选一，克数 1-1000 整数，同日同餐次防重复。

## D4 照片日志
POST /{id}/photo：仅 checked_in，path 须为 photos/ 下 jpg/png/webp 相对路径，目录穿越与绝对路径拒绝。

## D5 续住计费
POST /{id}/extend：续住 1-30 晚，续住区间逐晚查档期冲突，金额按房价乘晚数。

## D6 离店结算
POST /{id}/checkout：总晚数乘房价结算，状态 checked_out。
