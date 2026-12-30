# #20996 B5 跨端适配 · Laravel + Vue · 专家

选题：宠物寄养房态与喂养记录。数据规模：宠物 150 只、寄养间 40 间、订单 190 笔、喂养记录 760 条。
核心功能：房态日历、入住登记、喂养打卡、照片日志、续住计费、离店结算。

## 目录
- demand.md 任务说明（D1-D6 六项核心功能、状态表、鉴权规则）
- ENV.md 启动方式与接口表
- workspace/ 初始包（缺口：DomainService 与前端 lib，见 demand.md 标注）
- solution/ 参考解（完整实现，setup.sh 一键建工程并实跑测试）
- verifier/ 黑盒验证（起真实服务打 API 行为与权限，不读声称文件）
- evidence/ 本轮干净复跑日志与前端截图
- RIGHTS.md 来源与授权

## 验收
后端：cd solution && bash setup.sh，预期 php artisan test 全过、退出码 0。
黑盒：node verifier/verify.mjs solution 应全过（32/32）；workspace 须先 cd workspace && bash setup.sh 再跑同一 verifier，真起服务如实报通过/失败数（核心缺口 E_TODO 处真实失败，预期 23 过 9 败）。深度实证 node verifier/probe.mjs（60 项），界面实证前端 build 后 node verifier/ui-probe.mjs（9 项，含 44px 实测与截图）。
前端：cd solution/frontend && npm ci && npm run build 零报错。
演示账号与密码见 demand.md（密码 demo1234，仅本地演示，生产须改密并删除演示账号）。customer 只看自己名下预订。
