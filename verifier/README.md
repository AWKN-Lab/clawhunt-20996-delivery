# verifier 说明（黑盒）
- 前置：cd solution && bash setup.sh（建 build/backend、迁移、种子）。
- node verifier/verify.mjs solution：自起 Laravel 服务（端口可 VERIFY_PORT 覆盖），只通过 HTTP API 验证计数、六功能流程、边界与权限探针（guest 401、fake X-Role 401、错密码 401、低权限 403（含 staff 新建/取消 403）、customer 归属 IDOR 404、排序分页、登录限流 429）。不读种子计数声称文件，不测前端纯函数，不同正确实现只要满足 demand.md 接口即可通过。
- node verifier/verify.mjs workspace：先 cd workspace && bash setup.sh，verifier 真起 workspace/build 服务跑同一套检查，如实报告通过/失败数；核心服务缺口（DomainService 空实现）会在对应检查真实失败，不硬编码假失败。
- node verifier/probe.mjs：深度实证（solution），种子连跑两次规模与业务行哈希、照片 120 总数、并发争抢最后一间一成一拒回滚、逐晚容量、喂养/照片/续住/结算边界、token 哈希与审计内容、分页末页/越界/多 per_page。
- node verifier/ui-probe.mjs [输出目录]：界面实证，前端 build 后以无头 Chromium 登录店员/客户，断言新建预订角色禁用与原因、页面无明文演示密码、移动 390 触控目标实测不小于 44px，并重拍双端截图。
