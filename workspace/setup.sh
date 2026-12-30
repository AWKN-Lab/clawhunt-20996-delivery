#!/usr/bin/env bash
# 一键复现：拉 Laravel 11 骨架脚手架，依赖严格按包内 composer.lock 用 composer install 安装（不浮动 update）。
# 注意：重跑会 migrate:fresh 清空并重建本地 SQLite 演示库。
set -euo pipefail
cd "$(dirname "$0")"
mkdir -p build
if [ ! -f build/backend/artisan ]; then
  rm -rf build/backend
  composer create-project laravel/laravel:^11.0 build/backend --no-interaction --prefer-dist --no-install --no-scripts
fi
# 业务代码覆盖骨架；composer.json/composer.lock 以包内为准。
cp -r backend/app backend/routes backend/database build/backend/
HAS_TESTS=0
if [ -d backend/tests ]; then cp -r backend/tests build/backend/; HAS_TESTS=1; fi
cp backend/composer.json backend/composer.lock build/backend/
cp backend/.env.example build/backend/.env
python3 - <<'PY'
p='build/backend/bootstrap/app.php'; s=open(p).read()
if 'api:' not in s:
    s=s.replace("web: __DIR__.'/../routes/web.php',",
                "web: __DIR__.'/../routes/web.php',\n        api: __DIR__.'/../routes/api.php',")
    open(p,'w').write(s)
PY
cd build/backend
composer install --no-interaction --prefer-dist
sed -i 's#DB_DATABASE=.*#DB_DATABASE='"$PWD"'/database/database.sqlite#' .env
touch database/database.sqlite
python3 - <<'PY'
p='phpunit.xml'; s=open(p).read()
s=s.replace('<!-- <env name="DB_CONNECTION" value="sqlite"/> -->','<env name="DB_CONNECTION" value="sqlite"/>')
s=s.replace('<!-- <env name="DB_DATABASE" value=":memory:"/> -->','<env name="DB_DATABASE" value=":memory:"/>')
open(p,'w').write(s)
PY
php artisan key:generate --force
php artisan migrate:fresh --seed --force
if [ "$HAS_TESTS" = "1" ]; then php artisan test --filter='DomainTest|BoundaryTest|AuthBoundaryTest'; else echo "无 tests 目录（workspace 初始包），跳过测试，核心缺口见 demand.md"; fi
echo "SETUP_EXIT_CODE=0"
