import {spawn} from 'node:child_process';
import fs from 'node:fs'; import path from 'node:path'; import {fileURLToPath} from 'node:url';
// 黑盒验证：启动真实 Laravel 服务，只通过 HTTP API 测行为与权限，不读种子声称文件、不测前端纯函数。
// 用法：先 cd <target> && bash setup.sh，再 node verifier/verify.mjs <solution|workspace>
// workspace 模式同样真起 workspace/build 服务跑同一套检查，如实报告通过/失败数（核心缺口会真实失败，不硬编码）。
const root=path.dirname(path.dirname(fileURLToPath(import.meta.url)));
const target=process.argv[2]||'solution';
if(!['solution','workspace'].includes(target)){console.log('FAIL target 须为 solution 或 workspace');process.exit(1);}
let pass=0,fail=0; const results=[];
const check=(name,ok,extra='')=>{console.log((ok?'PASS ':'FAIL ')+name+(extra?' '+extra:''));results.push({name,ok});ok?pass++:fail++;};
const build=path.join(root,target,'build','backend');
if(!fs.existsSync(path.join(build,'artisan'))){console.log(`FAIL build missing: 先运行 cd ${target} && bash setup.sh`);process.exit(1);}
const PORT=Number(process.env.VERIFY_PORT||18001);
const BASE=`http://127.0.0.1:${PORT}/api`;
const server=spawn('php',['artisan','serve','--host=127.0.0.1','--port='+PORT],{cwd:build,stdio:'ignore'});
async function req(p,{method='GET',token,headers={},body}={}){
  const r=await fetch(BASE+p,{method,headers:{'Content-Type':'application/json',Accept:'application/json',
    ...(token?{Authorization:'Bearer '+token}:{}),...headers},
    body:body===undefined?undefined:JSON.stringify(body)});
  let j=null; try{j=await r.json();}catch(e){}
  return {status:r.status,json:j};
}
async function login(email){const r=await req('/auth/login',{method:'POST',body:{email,password:'demo1234'}});
  if(r.status!==200)throw new Error('login '+email+' -> '+r.status);return r.json;}
const sleep=ms=>new Promise(r=>setTimeout(r,ms));
async function waitUp(){for(let i=0;i<60;i++){try{const r=await fetch(`http://127.0.0.1:${PORT}/up`);if(r.ok)return;}catch(e){}await sleep(500);}throw new Error('server not up');}
try{
  await waitUp();
  let r=await req('/bookings'); check('guest 读订单 401',r.status===401);
  r=await req('/bookings',{headers:{'X-Role':'admin'}}); check('fake admin 自报头 401',r.status===401);
  r=await req('/auth/login',{method:'POST',body:{email:'admin@demo.local',password:'wrong'}});
  check('错密码登录 401',r.status===401);
  const staff=(await login('staff@demo.local')).token;
  const custLogin=await login('customer@demo.local'), cust=custLogin.token;
  const cust2=(await login('customer2@demo.local')).token;
  const admin=(await login('admin@demo.local')).token;
  check('四账号登录发 token',!!(staff&&cust&&cust2&&admin));
  check('宠物总数 150',(await req('/pets?per_page=1',{token:admin})).json.total===150);
  check('房间总数 40',(await req('/rooms?per_page=1',{token:admin})).json.total===40);
  const adminTotal=(await req('/bookings?per_page=1',{token:admin})).json.total;
  check('订单总数 >=190',adminTotal>=190);
  check('喂养总数 >=760',(await req('/feedings?per_page=1',{token:admin})).json.total>=760);
  const cal=await req('/calendar',{token:staff});
  check('房态日历 40 间',cal.status===200&&Array.isArray(cal.json)&&cal.json.length===40);
  // 归属校验（IDOR）：customer2 名下 reserved，customer 看/取消须 404，staff 可见；customer 列表只含自己。
  const theirs=(await req('/bookings?status=reserved&per_page=5',{token:cust2})).json.data?.[0];
  check('customer2 名下有 reserved 预订',!!theirs);
  if(theirs){
    r=await req(`/bookings/${theirs.id}`,{token:cust});
    check('customer 看他人预订 404',r.status===404);
    r=await req(`/bookings/${theirs.id}/cancel`,{method:'POST',token:cust});
    check('customer 取消他人预订 404',r.status===404);
    r=await req(`/bookings/${theirs.id}`,{token:staff});
    check('staff 看该预订 200 且未被取消',r.status===200&&r.json.booking.status==='reserved');
    r=await req('/bookings',{method:'POST',token:staff,body:{pet_id:1,room_id:1,checkin_date:'2099-01-01',checkout_date:'2099-01-03'}});
    check('staff 新建预订 403（新建归 customer）',r.status===403);
    r=await req(`/bookings/${theirs.id}/cancel`,{method:'POST',token:staff});
    check('staff 取消预订 403（取消归 customer）',r.status===403);
  }
  const custTotal=(await req('/bookings?per_page=1',{token:cust})).json.total;
  check('customer 列表只含自己（总数小于全量）',custTotal>0&&custTotal<adminTotal,`cust=${custTotal} admin=${adminTotal}`);
  // 排序与分页真接 API
  const p1=await req('/bookings?sort=total_cents&dir=desc&per_page=5&page=1',{token:staff});
  const p2=await req('/bookings?sort=total_cents&dir=desc&per_page=5&page=2',{token:staff});
  check('排序 desc + 分页 page2',p1.status===200&&p2.json.current_page===2
    &&p1.json.data[0].total_cents>=p1.json.data[4].total_cents
    &&p1.json.data[4].total_cents>=p2.json.data[0].total_cents
    &&p1.json.data[0].id!==p2.json.data[0].id);
  r=await req('/bookings?dir=sideways',{token:staff});
  check('非法排序方向 422',r.status===422);
  const d=off=>new Date(Date.now()+off*86400000).toISOString().slice(0,10);
  const off=40+Math.floor(Math.random()*30);
  r=await req('/bookings',{method:'POST',token:cust,body:{pet_id:1,room_id:1,checkin_date:d(-1),checkout_date:d(2)}});
  check('过去日期预订拒绝 422',r.status===422);
  const created=await req('/bookings',{method:'POST',token:cust,body:{pet_id:1,room_id:1,checkin_date:d(off),checkout_date:d(off+2)}});
  check('新建预订成功且归属为创建者',created.status===200&&created.json.total_cents>0
    &&created.json.owner_user_id===custLogin.user.id);
  r=await req(`/bookings/${created.json.id}/cancel`,{method:'POST',token:cust2});
  check('他人取消新建预订 404',r.status===404);
  r=await req(`/bookings/${created.json.id}/cancel`,{method:'POST',token:cust});
  check('本人取消预订成功',r.status===200&&r.json.status==='cancelled');
  const reserved=(await req('/bookings?status=reserved&per_page=5',{token:staff})).json.data[0];
  r=await req(`/bookings/${reserved.id}/checkin`,{method:'POST',token:cust});
  check('客户入住登记 403（角色绑定）',r.status===403);
  r=await req(`/bookings/${reserved.id}/checkin`,{method:'POST',token:staff});
  check('入住登记成功',r.status===200&&r.json.status==='checked_in');
  const inHouse=(await req('/bookings?status=checked_in&per_page=5',{token:staff})).json.data[0];
  r=await req(`/bookings/${inHouse.id}/feeding`,{method:'POST',token:staff,body:{meal:'早餐',grams:1.9}});
  check('小数克数拒绝 422',r.status===422);
  r=await req(`/bookings/${inHouse.id}/photo`,{method:'POST',token:staff,body:{path:'../../etc/passwd'}});
  check('照片路径穿越拒绝 422',r.status===422);
  r=await req(`/bookings/${inHouse.id}/photo`,{method:'POST',token:staff,body:{path:'photos/verify.jpg',note:'黑盒验证'}});
  check('照片日志成功',r.status===200);
  r=await req(`/bookings/${inHouse.id}/extend`,{method:'POST',token:staff,body:{nights:1.9}});
  check('小数续住拒绝 422',r.status===422);
  r=await req(`/bookings/${inHouse.id}/extend`,{method:'POST',token:staff,body:{nights:1}});
  check('续住计费成功',r.status===200&&r.json.added_cents>0);
  r=await req(`/bookings/${inHouse.id}/checkout`,{method:'POST',token:staff});
  check('离店结算成功',r.status===200&&r.json.status==='checked_out'&&r.json.total_cents>0);
  const show=await req(`/bookings/${inHouse.id}`,{token:staff});
  check('详情同步 checked_out+照片',show.json.booking.status==='checked_out'&&show.json.photos.some(p=>p.path==='photos/verify.jpg'));
  // 登录限流：探针邮箱连错 5 次后第 6 次 429（不锁演示账号）
  let last=0; for(let i=0;i<6;i++){last=(await req('/auth/login',{method:'POST',body:{email:'probe@demo.local',password:'wrong'}})).status;}
  check('登录限流第6次 429',last===429);
}catch(e){check('verifier runtime',false,String(e.message||e));}
finally{server.kill('SIGTERM');}
console.log(`RESULT target=${target} pass=${pass} fail=${fail}`);
console.log(JSON.stringify({target,pass,fail,results}));
process.exit(fail?1:0);
