<template>
<main :class="mode">
  <header class="topbar">
    <div class="brand">
      <div class="brand-icon" aria-hidden="true">
        <svg viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
          <path d="M3 10.5L12 3l9 7.5"/>
          <path d="M5 9.5V20a1 1 0 0 0 1 1h12a1 1 0 0 0 1-1V9.5"/>
          <circle cx="9.5" cy="13.5" r="1"/>
          <circle cx="14.5" cy="13.5" r="1"/>
          <path d="M9.5 17a2.5 2.5 0 0 0 5 0"/>
        </svg>
      </div>
      <div>
        <h1>宠物寄养房态与喂养记录</h1>
        <p class="sub">房态日历 · 入住登记 · 喂养打卡 · 照片日志 · 续住计费 · 离店结算</p>
      </div>
    </div>
    <div class="topbar-meta">
      <span v-if="user" class="badge info">{{roleLabel(user.role)}} · {{user.name}}</span>
      <span class="badge mode-badge" data-testid="mode">{{mode==='mobile'?'移动端布局':'桌面端布局'}}</span>
    </div>
  </header>

  <div v-if="msg" class="msg" :class="{err:msgErr}" data-testid="result">{{msg}}</div>

  <div class="stats">
    <div class="stat">
      <div class="stat-head">
        <span>寄养订单（当前账号可见）</span>
        <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="4" y="4" width="16" height="16" rx="2"/><path d="M8 9h8M8 13h8M8 17h5"/></svg>
      </div>
      <b data-testid="stat-total">{{bookingTotal}}</b>
      <small>已选筛选结果 {{listTotal}} 笔</small>
    </div>
    <div class="stat accent-info">
      <div class="stat-head">
        <span>入住中</span>
        <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M3 12l9-8 9 8"/><path d="M6 10v10h12V10"/></svg>
      </div>
      <b data-testid="stat-inhouse">{{statusCounts.checked_in||0}}</b>
      <small>占总订单 {{inhouseSharePct}}%</small>
    </div>
    <div class="stat accent-warn">
      <div class="stat-head">
        <span>已预订待入住</span>
        <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="3" y="5" width="18" height="16" rx="2"/><path d="M16 3v4M8 3v4M3 10h18"/></svg>
      </div>
      <b>{{statusCounts.reserved||0}}</b>
      <small>待办理入住与核验</small>
    </div>
    <div class="stat">
      <div class="stat-head">
        <span>宠物档案</span>
        <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="1.8"><circle cx="12" cy="14" r="4"/><circle cx="7" cy="9" r="1.5"/><circle cx="12" cy="7" r="1.5"/><circle cx="17" cy="9" r="1.5"/></svg>
      </div>
      <b>{{petTotal}}</b>
      <small>在册宠物服务对象</small>
    </div>
    <div class="stat">
      <div class="stat-head">
        <span>寄养间</span>
        <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M4 20V6a2 2 0 0 1 2-2h12a2 2 0 0 1 2 2v14"/><path d="M2 20h20M9 12h6"/></svg>
      </div>
      <b>{{rooms.length}}</b>
      <small>满房 {{fullRoomCount}} 间 · 可订 {{rooms.length-fullRoomCount}} 间</small>
    </div>
    <div class="stat accent-ok">
      <div class="stat-head">
        <span>所选日空闲容量</span>
        <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M4 17l5-5 4 4 7-8"/><path d="M16 8h4v4"/></svg>
      </div>
      <b>{{freeTotal}}</b>
      <small>占用率 {{occupancyPct}}%（{{usedTotal}}/{{capTotal}}）</small>
    </div>
  </div>

  <div class="statusbar" v-if="user" data-testid="status-bar">
    <span v-for="st in ['reserved','checked_in','checked_out','cancelled']" :key="st" class="badge" :class="badge(st)">{{statusLabel(st)}} {{statusCounts[st]||0}}</span>
    <span class="sub">权限范围：客户仅看本人预订；店员与管理员全量可见。新建与取消归客户，店员负责入住、喂养、照片、续住与结算。</span>
  </div>

  <div class="layout">
    <div class="col-left">
      <section class="card" v-if="!user">
        <h2>
          <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="4" y="11" width="16" height="9" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/></svg>
          登录
        </h2>
        <label>邮箱<input data-testid="login-email" v-model="email" placeholder="name@demo.local"></label>
        <label>密码<input data-testid="login-password" type="password" v-model="password"></label>
        <button data-testid="login-btn" @click="login">登录</button>
        <p class="sub hint-line">演示账号仅供本地验收，密码见任务说明，生产须改密并删除演示账号；角色由服务端决定。点选下方按钮填入邮箱，再输入密码登录。</p>
        <div class="btn-row">
          <button class="secondary" data-testid="login-staff" @click="email='staff@demo.local'">填入店员邮箱</button>
          <button class="secondary" data-testid="login-customer" @click="email='customer@demo.local'">填入客户邮箱</button>
          <button class="secondary" data-testid="login-admin" @click="email='admin@demo.local'">填入管理员邮箱</button>
        </div>
      </section>

      <section class="card" v-else>
        <h2>
          <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8"><circle cx="12" cy="8" r="4"/><path d="M4 20a8 8 0 0 1 16 0"/></svg>
          当前账号
        </h2>
        <div class="account-box">
          <div>
            <strong>{{user.name}}</strong>
            <span class="badge info">{{roleLabel(user.role)}}</span>
          </div>
          <p class="sub">{{user.email}}</p>
        </div>
        <p class="sub hint-line">演示账号仅供本地验收，生产须改密并删除演示账号。</p>
        <button class="secondary" data-testid="logout-btn" @click="logout">退出登录</button>
      </section>

      <section class="card">
        <h2>
          <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M12 5v14M5 12h14"/></svg>
          新建预订
        </h2>
        <div class="op-hint" :class="{warn:!canCreate}" data-testid="create-hint">{{createHint}}</div>
        <fieldset :disabled="!canCreate" class="create-fieldset">
        <label>宠物编号<input data-testid="pet-id" type="number" v-model.number="petId"></label>
        <label>房间
          <select data-testid="room-id" v-model.number="roomId">
            <option v-for="r in rooms" :key="r.room_id" :value="r.room_id">{{r.code}} · 容量{{r.capacity}}（余{{r.free}}） · ¥{{(r.nightly_price_cents/100).toFixed(0)}}/晚</option>
          </select>
        </label>
        <div class="two-col">
          <label>入住日期<input data-testid="checkin-date" type="date" v-model="checkinDate"></label>
          <label>离店日期<input data-testid="checkout-date" type="date" v-model="checkoutDate"></label>
        </div>
        <button data-testid="create-btn" :disabled="!canCreate" :title="createHint" @click="create">新建预订</button>
        </fieldset>
      </section>

      <section class="card">
        <h2>
          <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M9 11l3 3L22 4"/><path d="M21 12v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11"/></svg>
          订单操作
        </h2>
        <div v-if="detail" class="selected-banner">
          <span>已选订单 <strong>#{{detail.booking.id}}</strong></span>
          <span class="badge" :class="badge(detail.booking.status)">{{statusLabel(detail.booking.status)}}</span>
        </div>
        <p v-else class="sub">先在右侧点选一笔订单。</p>
        <div class="op-hint" :class="{warn: user && user.role==='customer'}">{{opHint}}</div>
        <div class="two-col">
          <label>餐次
            <select data-testid="meal" v-model="meal"><option>早餐</option><option>午餐</option><option>晚餐</option><option>加餐</option></select>
          </label>
          <label>克数<input data-testid="grams" type="number" v-model.number="grams"></label>
        </div>
        <label>照片路径（photos/ 下图片）<input data-testid="photo-path" v-model="photoPath"></label>
        <label>续住晚数<input data-testid="nights" type="number" v-model.number="nights"></label>
        <div class="op-grid">
          <button data-testid="checkin-btn" :disabled="!canCheckin" :title="btnReason('checkin')" @click="act('checkin')">入住登记</button>
          <button data-testid="feeding-btn" :disabled="!canInHouseStaff" :title="btnReason('inhouse')" @click="act('feeding',{meal,grams})">喂养打卡</button>
          <button data-testid="photo-btn" :disabled="!canInHouseStaff" :title="btnReason('inhouse')" @click="act('photo',{path:photoPath})">照片日志</button>
          <button data-testid="extend-btn" :disabled="!canInHouseStaff" :title="btnReason('inhouse')" @click="act('extend',{nights})">续住计费</button>
          <button data-testid="checkout-btn" :disabled="!canInHouseStaff" :title="btnReason('inhouse')" @click="act('checkout')">离店结算</button>
          <button class="danger" data-testid="cancel-btn" :disabled="!canCancel" :title="btnReason('cancel')" @click="act('cancel')">取消预订</button>
        </div>
      </section>

      <section class="card">
        <h2>
          <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M3 3v18h18"/><path d="M7 14l4-4 4 3 5-6"/></svg>
          今日运营摘要
        </h2>
        <div class="summary-grid">
          <div class="summary-item">
            <span>所选日床位占用</span>
            <b>{{usedTotal}} / {{capTotal}}</b>
            <small>{{calDate}} · 空余 {{freeTotal}}</small>
          </div>
          <div class="summary-item">
            <span>当前页订单总额</span>
            <b>¥{{(pageRevenueCents/100).toFixed(0)}}</b>
            <small>均单 ¥{{rows.length?((pageRevenueCents/rows.length)/100).toFixed(0):'0'}}</small>
          </div>
          <div class="summary-item">
            <span>7日峰值占用</span>
            <b>{{peakWeekDay?peakWeekDay.pct+'%':'—'}}</b>
            <small>{{peakWeekDay?peakWeekDay.label+'（余'+peakWeekDay.free+'）':'待加载'}}</small>
          </div>
          <div class="summary-item">
            <span>7日最低占用</span>
            <b>{{lowWeekDay?lowWeekDay.pct+'%':'—'}}</b>
            <small>{{lowWeekDay?lowWeekDay.label+'（余'+lowWeekDay.free+'）':'待加载'}}</small>
          </div>
        </div>
        <div class="ratio-bar-wrap" v-if="bookingTotal>0">
          <div class="ratio-labels">
            <span>订单结构分布（共 {{bookingTotal}} 笔）</span>
            <span>履约率 {{fulfillPct}}%</span>
          </div>
          <div class="ratio-bar">
            <i class="seg-info" :style="{width: pctOf(statusCounts.checked_in)+'%'}"></i>
            <i class="seg-warn" :style="{width: pctOf(statusCounts.reserved)+'%'}"></i>
            <i class="seg-ok" :style="{width: pctOf(statusCounts.checked_out)+'%'}"></i>
            <i class="seg-bad" :style="{width: pctOf(statusCounts.cancelled)+'%'}"></i>
          </div>
        </div>
      </section>

      <section class="card">
        <h2>
          <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M12 8v4l3 3"/><circle cx="12" cy="12" r="9"/></svg>
          待办与房态提醒
        </h2>
        <ul class="todo-list">
          <li>
            <span class="badge warn">待入住</span>
            <span>共 <strong>{{statusCounts.reserved||0}}</strong> 笔「已预订」订单等待办理入住或取消确认</span>
          </li>
          <li>
            <span class="badge" :class="fullRoomCount?'bad':'ok'">{{fullRoomCount?'满房预警':'容量充足'}}</span>
            <span v-if="fullRoomCount">所选日 <strong>{{fullRoomCount}}</strong> 间房已满：{{fullRoomPreview}}</span>
            <span v-else>所选日全部 {{rooms.length}} 间寄养间均有空余容量</span>
          </li>
          <li v-if="dueSoonRows.length">
            <span class="badge info">近期离店</span>
            <span>当前页有 <strong>{{dueSoonRows.length}}</strong> 笔在住订单将于近两日离店，点击直达：</span>
            <div class="chip-row">
              <button v-for="r in dueSoonRows.slice(0,5)" :key="r.id" class="chip-btn" @click="show(r.id)">#{{r.id}}（{{r.checkout_date.slice(5)}}）</button>
            </div>
          </li>
          <li v-else>
            <span class="badge ok">离店巡检</span>
            <span>当前页暂无今明两日到期离店的在住订单</span>
          </li>
        </ul>
      </section>

      <section class="card">
        <h2>
          <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M4 7h16M4 12h16M4 17h10"/></svg>
          房型容量与价目（实时统计）
        </h2>
        <div v-if="roomTiers.length" class="tier-list">
          <div v-for="t in roomTiers" :key="t.capacity" class="tier-item">
            <div class="tier-top">
              <strong>{{t.capacity}} 宠间（{{t.count}} 间）</strong>
              <span class="tier-price">¥{{(t.minPrice/100).toFixed(0)}}<template v-if="t.maxPrice>t.minPrice">~{{(t.maxPrice/100).toFixed(0)}}</template>/晚</span>
            </div>
            <div class="bar"><i :style="{width:(t.cap?t.used/t.cap*100:0)+'%'}"></i></div>
            <div class="tier-meta">
              <span>已占 {{t.used}} / {{t.cap}} 位</span>
              <span>空闲 {{t.free}} 位</span>
            </div>
          </div>
        </div>
        <p v-else class="sub">登录后加载实时房型与价目数据。</p>
      </section>
    </div>

    <div class="col-right">
      <section class="card">
        <h2>
          <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="3" y="4" width="18" height="17" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/></svg>
          房态日历
        </h2>
        <div class="flex">
          <label>日期<input data-testid="cal-date" type="date" v-model="calDate"></label>
          <button class="secondary" data-testid="cal-btn" @click="calendar">查询房态</button>
        </div>
        <p class="sub" data-testid="cal-result">共 {{rooms.length}} 间房，总容量 {{capTotal}}，已占用 {{usedTotal}}，空闲容量合计 {{freeTotal}}</p>
        <div class="heat" data-testid="heat-strip">
          <button type="button" v-for="d in week" :key="d.date" class="heatday" :class="{sel:d.date===calDate}" @click="calDate=d.date;calendar()">
            <span>{{d.label}}</span>
            <div class="heatbar"><i :style="{height:d.pct+'%'}"></i></div>
            <b>{{d.pct}}%</b>
            <span>空{{d.free}}</span>
          </button>
        </div>
        <p class="sub">未来 7 日占用热力（点选切换房态日）：柱高为占用率，数字为空闲容量。</p>
        <div class="grid">
          <button type="button" v-for="r in rooms" :key="r.room_id" class="tile" :class="{full:r.free===0,sel:roomId===r.room_id}" @click="roomId=r.room_id">
            <div class="tile-top">
              <b>{{r.code}}</b>
              <span class="badge" :class="r.free?'ok':'bad'">{{r.free?'可订':'已满'}}</span>
            </div>
            <div class="bar"><i :style="{width:(r.capacity?r.used/r.capacity*100:0)+'%'}"></i></div>
            <span class="tile-meta">占用 {{r.used}}/{{r.capacity}} · ¥{{(r.nightly_price_cents/100).toFixed(0)}}/晚</span>
          </button>
        </div>
      </section>

      <section class="card">
        <h2>
          <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M4 6h16M4 12h16M4 18h16"/></svg>
          寄养订单
        </h2>
        <div class="flex">
          <label>状态筛选
            <select data-testid="status-filter" v-model="statusFilter" @change="loadBookings(1)">
              <option value="">全部</option>
              <option value="reserved">已预订</option>
              <option value="checked_in">入住中</option>
              <option value="checked_out">已离店</option>
              <option value="cancelled">已取消</option>
            </select>
          </label>
          <label>排序
            <select data-testid="sort-select" v-model="sortBy" @change="loadBookings(1)">
              <option value="id">单号</option>
              <option value="checkin_date">入住日期</option>
              <option value="total_cents">金额</option>
            </select>
          </label>
          <label>方向
            <select data-testid="dir-select" v-model="sortDir" @change="loadBookings(1)">
              <option value="asc">升序</option>
              <option value="desc">降序</option>
            </select>
          </label>
          <label>每页
            <select data-testid="per-page-select" v-model.number="perPage" @change="loadBookings(1)">
              <option :value="10">10</option>
              <option :value="15">15</option>
              <option :value="30">30</option>
              <option :value="50">50</option>
            </select>
          </label>
          <button class="secondary" data-testid="list-btn" @click="loadBookings(page)">刷新列表</button>
        </div>
        <div class="flex pager">
          <button class="secondary" data-testid="page-prev" :disabled="page<=1" @click="loadBookings(page-1)">上一页</button>
          <span data-testid="page-info">第 {{page}} / {{lastPage}} 页 · 共 {{listTotal}} 笔</span>
          <button class="secondary" data-testid="page-next" :disabled="page>=lastPage" @click="loadBookings(page+1)">下一页</button>
        </div>
        <table>
          <thead>
            <tr><th>单号</th><th>归属客户</th><th>宠物/房间</th><th>寄养期</th><th>金额</th><th>状态</th></tr>
          </thead>
          <tbody>
            <tr v-for="row in rows" :key="row.id" class="row" :class="{sel:detail&&detail.booking.id===row.id}" @click="show(row.id)">
              <td data-label="单号"><strong>#{{row.id}}</strong></td>
              <td data-label="归属客户">客户#{{row.owner_user_id||'—'}}</td>
              <td data-label="宠物/房间">宠物{{row.pet_id}} · 房{{row.room_id}}</td>
              <td data-label="寄养期">{{row.checkin_date}} → {{row.checkout_date}}</td>
              <td data-label="金额"><strong>¥{{(row.total_cents/100).toFixed(2)}}</strong></td>
              <td data-label="状态"><span class="badge" :class="badge(row.status)">{{statusLabel(row.status)}}</span></td>
            </tr>
          </tbody>
        </table>
      </section>

      <section class="card" v-if="detail" data-testid="detail">
        <h2>
          <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8"><circle cx="12" cy="12" r="9"/><path d="M12 10v6M12 7h.01"/></svg>
          订单 #{{detail.booking.id}} 详情
        </h2>
        <dl class="kv">
          <dt>宠物</dt><dd>{{detail.pet?detail.pet.name+'（'+detail.pet.species+'，'+detail.pet.weight_grams+'克）':detail.booking.pet_id}}</dd>
          <dt>房间</dt><dd>{{detail.room?detail.room.code:detail.booking.room_id}}</dd>
          <dt>寄养期</dt><dd>{{detail.booking.checkin_date}} → {{detail.booking.checkout_date}}</dd>
          <dt>金额</dt><dd>¥{{(detail.booking.total_cents/100).toFixed(2)}}</dd>
          <dt>状态</dt><dd><span class="badge" :class="badge(detail.booking.status)">{{statusLabel(detail.booking.status)}}</span></dd>
          <dt>归属客户</dt><dd>客户#{{detail.booking.owner_user_id||'—'}}（客户仅可见本人预订）</dd>
          <dt>晚数</dt><dd>{{detailNights}} 晚 · 房价 ¥{{detail.room?(detail.room.nightly_price_cents/100).toFixed(0):'—'}}/晚</dd>
        </dl>
        <div class="detail-split">
          <div class="detail-pane">
            <h3>喂养记录（{{detail.feedings.length}}）</h3>
            <ul class="log-list" v-if="detail.feedings.length">
              <li v-for="f in detail.feedings.slice(-8)" :key="f.id">
                <span>{{f.feed_date}} · {{f.meal}}</span>
                <b>{{f.grams}} 克</b>
              </li>
            </ul>
            <p v-else class="sub">暂无喂养记录</p>
          </div>
          <div class="detail-pane">
            <h3>照片日志（{{detail.photos.length}}）</h3>
            <ul class="log-list" v-if="detail.photos.length">
              <li v-for="p in detail.photos" :key="p.id">
                <span>{{p.path}}</span>
                <small>{{p.note||'无备注'}}</small>
              </li>
            </ul>
            <p v-else class="sub">暂无照片日志</p>
          </div>
        </div>
        <button class="secondary" data-testid="detail-btn" @click="show(detail.booking.id)">刷新详情</button>
      </section>
    </div>
  </div>
</main>
</template>

<script setup>
import {ref,onMounted,computed} from 'vue';
const token=ref(localStorage.getItem('b5_token')||'');
const user=ref(null);
const email=ref('');
const password=ref('');
const msg=ref('');
const msgErr=ref(false);
function say(t,err=false){msg.value=t;msgErr.value=err;}
async function api(path,opts={}){
  const r=await fetch(path,{...opts,headers:{'Content-Type':'application/json',
    ...(token.value?{Authorization:'Bearer '+token.value}:{}),...(opts.headers||{})}});
  const j=await r.json().catch(()=>({}));
  if(!r.ok)throw new Error(j.message||j.error||('HTTP '+r.status));
  return j;
}
async function login(){
  try{
    const j=await api('/api/auth/login',{method:'POST',body:JSON.stringify({email:email.value,password:password.value})});
    token.value=j.token;user.value=j.user;localStorage.setItem('b5_token',j.token);
    say('已登录：'+j.user.name+'（'+roleLabel(j.user.role)+'）');
    await refresh();
  }catch(e){say(e.message,true);}
}
function logout(){
  token.value='';user.value=null;localStorage.removeItem('b5_token');
  rows.value=[];rooms.value=[];detail.value=null;statusCounts.value={};week.value=[];
  bookingTotal.value=0;petTotal.value=0;listTotal.value=0;page.value=1;lastPage.value=1;
}
async function restore(){
  if(!token.value)return;
  try{user.value=(await api('/api/auth/me')).user;await refresh();}
  catch(e){logout();}
}
const width=ref(window.innerWidth);
addEventListener('resize',()=>width.value=window.innerWidth);
const mode=computed(()=>width.value<900?'mobile':'desktop');

const rows=ref([]),rooms=ref([]),detail=ref(null);
const calDate=ref(new Date().toISOString().slice(0,10));
const petId=ref(1),roomId=ref(1),meal=ref('早餐'),grams=ref(120),photoPath=ref('photos/a.jpg'),nights=ref(1);
const checkinDate=ref(new Date(Date.now()+86400000*7).toISOString().slice(0,10));
const checkoutDate=ref(new Date(Date.now()+86400000*9).toISOString().slice(0,10));
const statusFilter=ref(''),bookingTotal=ref(0),petTotal=ref(0);
const sortBy=ref('id'),sortDir=ref('asc'),perPage=ref(15),page=ref(1),lastPage=ref(1),listTotal=ref(0);
const statusCounts=ref({}),week=ref([]);

const statusLabel=s=>({reserved:'已预订',checked_in:'入住中',checked_out:'已离店',cancelled:'已取消'}[s]||s);
const roleLabel=r=>({admin:'管理员',staff:'店员',customer:'客户'}[r]||r);
const actLabel=a=>({checkin:'入住登记',feeding:'喂养打卡',photo:'照片日志',extend:'续住计费',checkout:'离店结算',cancel:'取消预订'}[a]||a);
const badge=s=>({checked_in:'info',checked_out:'ok',cancelled:'bad'}[s]||'warn');

const capTotal=computed(()=>rooms.value.reduce((a,r)=>a+r.capacity,0));
const usedTotal=computed(()=>rooms.value.reduce((a,r)=>a+r.used,0));
const freeTotal=computed(()=>rooms.value.reduce((a,r)=>a+r.free,0));
const occupancyPct=computed(()=>capTotal.value?Math.round(usedTotal.value/capTotal.value*100):0);
const fullRoomCount=computed(()=>rooms.value.filter(r=>r.free===0).length);
const fullRoomPreview=computed(()=>{
  const codes=rooms.value.filter(r=>r.free===0).map(r=>r.code);
  return codes.slice(0,4).join('、')+(codes.length>4?' 等':'');
});
const inhouseSharePct=computed(()=>bookingTotal.value?Math.round(((statusCounts.value.checked_in||0)/bookingTotal.value)*100):0);
const fulfillPct=computed(()=>{
  const t=bookingTotal.value;
  if(!t)return 0;
  const active=(statusCounts.value.checked_in||0)+(statusCounts.value.checked_out||0);
  return Math.round((active/t)*100);
});
const pctOf=v=>bookingTotal.value?((v||0)/bookingTotal.value)*100:0;

const pageRevenueCents=computed(()=>rows.value.reduce((a,r)=>a+(r.total_cents||0),0));
const peakWeekDay=computed(()=>week.value.length?week.value.reduce((best,d)=>d.pct>best.pct?d:best,week.value[0]):null);
const lowWeekDay=computed(()=>week.value.length?week.value.reduce((low,d)=>d.pct<low.pct?d:low,week.value[0]):null);

const dueSoonRows=computed(()=>{
  const tomorrow=new Date(Date.now()+86400000*2).toISOString().slice(0,10);
  return rows.value.filter(r=>r.status==='checked_in' && r.checkout_date<=tomorrow);
});

const roomTiers=computed(()=>{
  const map={};
  for(const r of rooms.value){
    if(!map[r.capacity])map[r.capacity]={capacity:r.capacity,count:0,cap:0,used:0,free:0,minPrice:r.nightly_price_cents,maxPrice:r.nightly_price_cents};
    const t=map[r.capacity];
    t.count++;t.cap+=r.capacity;t.used+=r.used;t.free+=r.free;
    if(r.nightly_price_cents<t.minPrice)t.minPrice=r.nightly_price_cents;
    if(r.nightly_price_cents>t.maxPrice)t.maxPrice=r.nightly_price_cents;
  }
  return Object.values(map).sort((a,b)=>a.capacity-b.capacity);
});

const detailNights=computed(()=>detail.value?Math.max(1,Math.round(
  (new Date(detail.value.booking.checkout_date)-new Date(detail.value.booking.checkin_date))/86400000)):0);

const isStaffOrAdmin=computed(()=>!!user.value && (user.value.role==='staff' || user.value.role==='admin'));
const canCheckin=computed(()=>isStaffOrAdmin.value && !!detail.value && detail.value.booking.status==='reserved');
const canInHouseStaff=computed(()=>isStaffOrAdmin.value && !!detail.value && detail.value.booking.status==='checked_in');
const canCreate=computed(()=>!!user.value && (user.value.role==='customer' || user.value.role==='admin'));
const createHint=computed(()=>{
  if(!user.value)return '请先登录。新建预订归客户账号，管理员可代办。';
  if(user.value.role==='staff')return '当前为店员账号：新建与取消预订归客户，表单已禁用；店员负责入住、喂养、照片、续住与结算。';
  return '当前账号可新建预订，归属为创建者本人。';
});
const canCancel=computed(()=>!!user.value && (user.value.role==='customer' || user.value.role==='admin')
  && !!detail.value && detail.value.booking.status==='reserved');

const opHint=computed(()=>{
  if(!user.value)return '请先登录后再执行订单操作。';
  if(!detail.value)return '请先在右侧列表点选一笔订单，系统将按角色与订单状态启用对应按钮。';
  const st=detail.value.booking.status;
  if(user.value.role==='customer'){
    if(st==='reserved')return '当前为客户账号：仅可点击「取消预订」；入住、喂养、照片、续住及结算仅限店员或管理员操作，已禁用。';
    return '当前为客户账号且订单状态为「'+statusLabel(st)+'」：店员与管理员专属操作及取消预订均已禁用。';
  }
  if(st==='reserved' && user.value.role==='staff')return '当前为店员账号、订单「已预订」：可执行「入住登记」；取消预订归客户，已禁用；喂养、照片、续住、结算需入住后可用。';
  if(st==='reserved')return '当前订单「已预订」：可执行「入住登记」或「取消预订」；喂养、照片、续住、结算需入住后可用。';
  if(st==='checked_in')return '当前订单「入住中」：可执行喂养打卡、照片日志、续住计费、离店结算；入住与取消已禁用。';
  return '当前订单处于终态「'+statusLabel(st)+'」，所有变更操作均已禁用。';
});

function btnReason(kind){
  if(!user.value)return '请先登录';
  if(!detail.value)return '请先选择订单';
  const st=detail.value.booking.status;
  if(kind==='checkin'){
    if(!isStaffOrAdmin.value)return '客户账号无权办理入住（需店员或管理员）';
    if(st!=='reserved')return '仅「已预订」状态可办理入住';
    return '';
  }
  if(kind==='inhouse'){
    if(!isStaffOrAdmin.value)return '客户账号无权执行店内护理/计费操作（需店员或管理员）';
    if(st!=='checked_in')return '仅「入住中」状态可执行此操作';
    return '';
  }
  if(kind==='cancel'){
    if(user.value.role==='staff')return '店员无取消权限，取消预订归客户';
    if(st!=='reserved')return '仅「已预订」状态可取消预订';
    return '';
  }
  return '';
}

async function calendar(){
  if(!user.value)return;
  try{rooms.value=await api('/api/calendar?date='+calDate.value);await loadWeek();}
  catch(e){say(e.message,true);}
}
async function loadWeek(){
  const base=new Date(calDate.value+'T00:00:00');
  const dates=[];
  for(let i=0;i<7;i++){
    const dt=new Date(base.getTime()+i*86400000);
    dates.push(dt.toISOString().slice(0,10));
  }
  const cals=await Promise.all(dates.map(ds=>api('/api/calendar?date='+ds)));
  week.value=dates.map((ds,i)=>{
    const cal=cals[i];
    const cap=cal.reduce((a,r)=>a+r.capacity,0),used=cal.reduce((a,r)=>a+r.used,0);
    return {date:ds,label:ds.slice(5),pct:cap?Math.round(used/cap*100):0,free:cap-used};
  });
}
async function loadBookings(p=1){
  if(!user.value)return;
  const q=new URLSearchParams({per_page:perPage.value,page:p,sort:sortBy.value,dir:sortDir.value});
  if(statusFilter.value)q.set('status',statusFilter.value);
  const j=await api('/api/bookings?'+q.toString());
  rows.value=j.data||[];page.value=j.current_page||p;lastPage.value=j.last_page||1;listTotal.value=j.total||0;
  if(!statusFilter.value)bookingTotal.value=j.total||0;
}
async function loadStatusCounts(){
  const statuses=['reserved','checked_in','checked_out','cancelled'];
  const res=await Promise.all(statuses.map(st=>api('/api/bookings?per_page=1&status='+st)));
  const out={};
  statuses.forEach((st,i)=>{out[st]=res[i].total||0;});
  statusCounts.value=out;
  bookingTotal.value=Object.values(out).reduce((a,b)=>a+b,0);
}
async function refresh(){
  petTotal.value=(await api('/api/pets?per_page=1')).total||0;
  await Promise.all([calendar(),loadStatusCounts(),loadBookings(1)]);
}
async function show(id){try{detail.value=await api('/api/bookings/'+id);}catch(e){say(e.message,true);}}
async function create(){
  try{
    const j=await api('/api/bookings',{method:'POST',body:JSON.stringify(
      {pet_id:petId.value,room_id:roomId.value,checkin_date:checkinDate.value,checkout_date:checkoutDate.value})});
    say('预订成功 #'+j.id+'，'+j.nights+' 晚共 ¥'+(j.total_cents/100).toFixed(2));
    await Promise.all([loadStatusCounts(),loadBookings(1),calendar()]);
    await show(j.id);
  }catch(e){say(e.message,true);}
}
async function act(name,body={}){
  if(!detail.value){say('先点选一笔订单',true);return;}
  try{
    const j=await api('/api/bookings/'+detail.value.booking.id+'/'+name,{method:'POST',body:JSON.stringify(body)});
    say('操作成功：'+actLabel(name)+(j.status?'，状态 '+statusLabel(j.status):'')+(j.total_cents?'，结算 ¥'+(j.total_cents/100).toFixed(2):''));
    await Promise.all([loadStatusCounts(),loadBookings(page.value),calendar()]);
    await show(detail.value.booking.id);
  }catch(e){say(e.message,true);}
}
onMounted(restore);
</script>

<style>
*{box-sizing:border-box}
body{
  margin:0;
  font-family:system-ui,-apple-system,"PingFang SC","Microsoft YaHei",sans-serif;
  color:#23201b;
  background-color:#f4efe6;
  background-image:
    radial-gradient(circle at 12% 8%,rgba(201,138,61,.16),transparent 36%),
    radial-gradient(circle at 88% 18%,rgba(46,107,79,.10),transparent 32%),
    radial-gradient(rgba(138,90,43,.09) 1px,transparent 1px);
  background-size:100% 100%,100% 100%,20px 20px;
}
main{max-width:1320px;width:100%;margin:0 auto;padding:20px 24px}
.topbar{
  display:flex;justify-content:space-between;align-items:center;gap:14px;flex-wrap:wrap;
  background:linear-gradient(135deg,#fffdf9 0%,#f8f1e4 100%);
  border:1px solid #dfd5c3;border-radius:16px;padding:16px 20px;
  box-shadow:0 4px 16px rgba(64,46,24,.06),inset 0 1px 0 rgba(255,255,255,.85);
}
.brand{display:flex;align-items:center;gap:14px}
.brand-icon{
  width:46px;height:46px;border-radius:12px;display:flex;align-items:center;justify-content:center;
  background:linear-gradient(135deg,#9b6633,#74481e);color:#fffdf8;flex-shrink:0;
  box-shadow:0 3px 10px rgba(138,90,43,.28);
}
.topbar-meta{display:flex;gap:8px;align-items:center;flex-wrap:wrap}
h1{font-size:24px;line-height:1.25;margin:0 0 4px;letter-spacing:-.01em}
h2{font-size:16px;margin:0 0 12px;display:flex;align-items:center;gap:8px;color:#2b251c}
h3{font-size:14px;margin:0 0 8px;color:#4a4232}
.sub{color:#6b655a;margin:0;font-size:13px;line-height:1.5}
.hint-line{margin:10px 0 4px}
.layout{display:grid;grid-template-columns:390px 1fr;gap:18px;align-items:start;margin-top:16px}
.card{
  background:linear-gradient(180deg,#ffffff 0%,#fcf9f2 100%);
  border:1px solid #dfd5c3;border-radius:16px;padding:16px 18px;
  box-shadow:0 2px 6px rgba(60,50,20,.05),0 10px 24px rgba(60,50,20,.03),inset 0 1px 0 rgba(255,255,255,.85);
  margin-bottom:16px;
}
.stats{display:grid;grid-template-columns:repeat(6,1fr);gap:12px;margin:16px 0}
.stat{
  background:linear-gradient(180deg,#ffffff 0%,#faf5eb 100%);
  border:1px solid #dfd5c3;border-radius:14px;padding:13px 14px;
  box-shadow:0 2px 6px rgba(60,50,20,.04);
  display:flex;flex-direction:column;gap:4px;
}
.stat.accent-info{border-top:3px solid #24507e}
.stat.accent-warn{border-top:3px solid #c98a3d}
.stat.accent-ok{border-top:3px solid #2e6b4f}
.stat-head{display:flex;justify-content:space-between;align-items:center;gap:6px;color:#6b655a;font-size:12px}
.stat b{font-size:24px;line-height:1.15;display:block;color:#23201b}
.stat small{color:#7c7467;font-size:12px}
.statusbar{
  display:flex;gap:8px;flex-wrap:wrap;align-items:center;
  padding:10px 14px;background:rgba(255,253,248,.82);border:1px solid #e3ddd0;border-radius:12px;
}
.account-box{padding:10px 12px;border-radius:10px;background:#f7f2e7;border:1px solid #e7decb;margin-bottom:8px}
.account-box strong{font-size:15px;margin-right:8px}
.selected-banner{display:flex;justify-content:space-between;align-items:center;padding:8px 12px;background:#f6efe0;border:1px solid #e3d5b8;border-radius:10px;margin-bottom:8px;font-size:14px}
.op-hint{font-size:12px;line-height:1.5;color:#5d5342;background:#f5f0e5;border-left:3px solid #8a5a2b;padding:8px 10px;border-radius:6px;margin:8px 0}
.op-hint.warn{background:#fdf3e4;border-left-color:#c98a3d;color:#7a4e10}
.two-col{display:grid;grid-template-columns:1fr 1fr;gap:10px}
.create-fieldset{border:0;margin:0;padding:0;min-width:0}
.create-fieldset:disabled{opacity:.55}
.op-grid{display:grid;grid-template-columns:1fr 1fr;gap:8px;margin-top:10px}
.op-grid button{margin:0;width:100%}
.btn-row{display:flex;gap:8px;flex-wrap:wrap;margin-top:8px}
.heat{display:grid;grid-template-columns:repeat(7,1fr);gap:8px;margin:12px 0}
.heatday{
  border:1px solid #dfd5c3;border-radius:10px;padding:8px 4px;text-align:center;cursor:pointer;
  background:#fffdf8;font-size:12px;color:#6b655a;min-height:44px;margin:0;display:block;width:100%;
}
.heatday:hover{border-color:#8a5a2b;background:#faf4e8}
.heatday.sel{outline:2px solid #8a5a2b;background:#f6ecda}
.heatday b{display:block;color:#23201b;font-size:14px}
.heatbar{height:56px;display:flex;align-items:flex-end;background:#f1e8d6;border-radius:6px;overflow:hidden;margin:6px 10px}
.heatbar i{display:block;width:100%;background:linear-gradient(180deg,#d09143,#8a5a2b)}
.pager{align-items:center;margin:12px 0}
.pager span{text-align:center;color:#6b655a;font-size:14px}
label{display:block;font-size:13px;color:#55503f;margin:10px 0 4px}
input,select,textarea{width:100%;min-height:44px;padding:10px 12px;border:1px solid #cfc6b4;border-radius:10px;font-size:15px;background:#fff;color:#23201b}
input:focus,select:focus{outline:2px solid rgba(138,90,43,.28);border-color:#8a5a2b}
button{
  min-height:44px;padding:10px 16px;border:0;border-radius:10px;
  background:linear-gradient(180deg,#966331,#805124);color:#fff;font-size:14px;font-weight:600;
  cursor:pointer;margin:6px 6px 0 0;transition:opacity .15s,filter .15s,transform .1s;
}
button:hover:not(:disabled){filter:brightness(1.06)}
button.secondary{background:#efe8d8;color:#4a4232;border:1px solid #dfd4be}
button.danger{background:linear-gradient(180deg,#be4835,#a43726)}
button:disabled{
  opacity:.42;cursor:not-allowed;filter:grayscale(.65);
  background:#d8d1c4 !important;color:#6d665a !important;
  border:1px dashed #b9b09f !important;box-shadow:none !important;
}
.badge{display:inline-block;padding:3px 10px;border-radius:999px;font-size:12px;font-weight:600;background:#efe9db;color:#5a4a2a}
.badge.ok{background:#e0efe3;color:#235c39}
.badge.warn{background:#fbe8c8;color:#8a5a00}
.badge.bad{background:#f8d7d0;color:#93321f}
.badge.info{background:#dbe7f5;color:#24507e}
.mode-badge{background:#23201b;color:#f6f0e4}
table{width:100%;border-collapse:collapse}
th,td{text-align:left;padding:11px 8px;border-bottom:1px solid #eee6d6;font-size:14px}
th{font-size:12px;color:#6b655a;text-transform:uppercase;letter-spacing:.03em}
tr.row{cursor:pointer;min-height:44px}
tr.row:hover{background:#faf6ec}
tr.sel{background:#f3ead7}
.msg{padding:12px 14px;border-radius:12px;background:#e0efe3;border:1px solid #bfd9c4;color:#1e4d30;margin:12px 0;font-size:14px}
.msg.err{background:#f8d7d0;border-color:#e8b6ac;color:#7a2618}
.grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(148px,1fr));gap:10px;margin-top:10px}
.tile{
  border:1px solid #dfd5c3;border-radius:12px;padding:11px 12px;background:#fffdf8;
  cursor:pointer;text-align:left;color:#23201b;width:100%;min-height:44px;margin:0;font-weight:400;
}
.tile:hover{border-color:#8a5a2b}
.tile.sel{outline:2px solid #8a5a2b;background:#faf2e2}
.tile.full{opacity:.68;background:#f8f4ec}
.tile-top{display:flex;justify-content:space-between;align-items:center}
.tile-meta{font-size:12px;color:#6b655a}
.bar{height:8px;background:#eee6d6;border-radius:99px;overflow:hidden;margin:8px 0}
.bar i{display:block;height:100%;background:linear-gradient(90deg,#c98a3d,#8a5a2b)}
.kv{display:grid;grid-template-columns:108px 1fr;gap:8px 12px;font-size:14px;background:#faf6ed;padding:12px;border-radius:12px;border:1px solid #ebe2d0}
.kv dt{color:#6b655a}.kv dd{margin:0;font-weight:500}
.flex{display:flex;gap:10px;flex-wrap:wrap;align-items:end}
.flex>*{flex:1;min-width:130px}
.summary-grid{display:grid;grid-template-columns:1fr 1fr;gap:10px}
.summary-item{background:#f9f5ec;border:1px solid #e8dfd0;border-radius:10px;padding:10px 12px;display:flex;flex-direction:column;gap:2px}
.summary-item span{font-size:12px;color:#6b655a}
.summary-item b{font-size:18px;color:#23201b}
.summary-item small{font-size:11px;color:#7b7366}
.ratio-bar-wrap{margin-top:12px}
.ratio-labels{display:flex;justify-content:space-between;font-size:12px;color:#6b655a;margin-bottom:6px}
.ratio-bar{height:10px;border-radius:99px;overflow:hidden;display:flex;background:#eee6d6}
.ratio-bar i{display:block;height:100%}
.seg-info{background:#24507e}.seg-warn{background:#d09143}.seg-ok{background:#2e6b4f}.seg-bad{background:#b3402e}
.todo-list{list-style:none;padding:0;margin:0;display:flex;flex-direction:column;gap:10px}
.todo-list li{font-size:13px;line-height:1.5;color:#3d372d;background:#faf6ed;border:1px solid #ebe2d0;border-radius:10px;padding:10px 12px;display:flex;flex-direction:column;gap:6px;align-items:flex-start}
.chip-row{display:flex;flex-wrap:wrap;gap:6px;width:100%}
.chip-btn{min-height:44px;padding:8px 12px;margin:0;font-size:12px;background:#efe8d8;color:#4a4232;border:1px solid #d9cdb6}
.tier-list{display:flex;flex-direction:column;gap:10px}
.tier-item{background:#faf6ed;border:1px solid #ebe2d0;border-radius:10px;padding:10px 12px}
.tier-top,.tier-meta{display:flex;justify-content:space-between;align-items:center;font-size:13px}
.tier-price{font-weight:700;color:#8a5a2b}
.tier-meta{font-size:12px;color:#6b655a}
.detail-split{display:grid;grid-template-columns:1fr 1fr;gap:12px;margin:14px 0}
.detail-pane{background:#faf6ed;border:1px solid #ebe2d0;border-radius:12px;padding:12px}
.log-list{list-style:none;padding:0;margin:0;display:flex;flex-direction:column;gap:6px}
.log-list li{display:flex;justify-content:space-between;gap:8px;font-size:13px;padding:6px 0;border-bottom:1px dashed #e2d7c3}
.log-list li:last-child{border-bottom:0}
.log-list small{color:#6b655a;text-align:right}
@media(max-width:900px){
  main{padding:12px}
  .layout{grid-template-columns:1fr}
  .stats{grid-template-columns:repeat(2,1fr)}
  .heat{grid-template-columns:repeat(7,1fr);gap:4px}
  .heatbar{margin:6px 2px}
  .detail-split,.two-col,.summary-grid{grid-template-columns:1fr}
  table,thead,tbody,tr,td{display:block}
  thead{display:none}
  tr.row{border:1px solid #dfd5c3;border-radius:12px;padding:10px;margin-bottom:10px;background:#fffdf9}
  td{border:0;padding:5px 6px;display:flex;justify-content:space-between;align-items:center;gap:8px}
  td::before{content:attr(data-label);font-size:12px;color:#6b655a;font-weight:600}
  button{flex:1;min-width:44px}
}
</style>
