<?php
namespace App\Services;
use Illuminate\Support\Facades\DB;
use App\Support\ApiAuth;
class DomainService {
    private function validDate(?string $d): bool {
        if (!$d) return false;
        $t = \DateTime::createFromFormat('Y-m-d', $d);
        return $t && $t->format('Y-m-d') === $d;
    }
    // SQLite 无行锁语义：写事务先以同值 UPDATE 取得数据库写锁并设 busy_timeout，
    // 并发争抢同一容量时后到者排队等前者提交，再按最新占用判定，拒绝者不落单。
    private function writeLock(string $table, int $id): void {
        DB::statement('PRAGMA busy_timeout = 5000');
        DB::table($table)->where('id',$id)->update(['updated_at'=>DB::raw('updated_at')]);
    }
    private function peakUsed(int $roomId, string $in, string $out, ?int $excludeId = null): int {
        $peak = 0;
        for ($d = strtotime($in); $d < strtotime($out); $d += 86400) {
            $date = date('Y-m-d', $d);
            $q = DB::table('bookings')->where('room_id',$roomId)
                ->where('checkin_date','<=',$date)->where('checkout_date','>',$date)
                ->whereIn('status',['reserved','checked_in']);
            if ($excludeId) $q->where('id','!=',$excludeId);
            $peak = max($peak, $q->count());
        }
        return $peak;
    }
    public function calendar(string $date): array { // 房态日历：一条聚合查询算每间房占用与剩余
        if (!$this->validDate($date)) return ['error'=>'E_RANGE','message'=>'日期须为 Y-m-d'];
        $used = DB::table('bookings')->where('checkin_date','<=',$date)
            ->where('checkout_date','>',$date)->whereIn('status',['reserved','checked_in'])
            ->selectRaw('room_id, COUNT(*) as c')->groupBy('room_id');
        return DB::table('rooms')->leftJoinSub($used,'u','u.room_id','=','rooms.id')
            ->orderBy('rooms.id')->select('rooms.*','u.c as used_c')->get()->map(function($r){
            $u = (int)($r->used_c ?? 0);
            return ['room_id'=>$r->id,'code'=>$r->code,'capacity'=>$r->capacity,'used'=>$u,
                'free'=>max(0,$r->capacity-$u),'nightly_price_cents'=>$r->nightly_price_cents];
        })->all();
    }
    public function createBooking(int $petId,int $roomId,string $in,string $out,int $ownerUserId): array { // 新建预订：未来日期、逐晚容量、总价按晚数计
        if (!$this->validDate($in) || !$this->validDate($out)) return ['error'=>'E_RANGE','message'=>'日期须为 Y-m-d'];
        if ($in < date('Y-m-d')) return ['error'=>'E_RANGE','message'=>'入住日期已过，不可预订'];
        $nights = (int)((strtotime($out)-strtotime($in))/86400);
        if ($nights < 1 || $nights > 60) return ['error'=>'E_RANGE','message'=>'寄养 1-60 晚'];
        return DB::transaction(function() use ($petId,$roomId,$in,$out,$nights,$ownerUserId){
            $this->writeLock('rooms',$roomId);
            if (!DB::table('pets')->find($petId)) return ['error'=>'E404','message'=>'宠物不存在'];
            $room = DB::table('rooms')->lockForUpdate()->find($roomId);
            if (!$room) return ['error'=>'E404','message'=>'房间不存在'];
            if ($this->peakUsed($roomId,$in,$out) + 1 > $room->capacity)
                return ['error'=>'E_CAPACITY','message'=>'该时段房态已满'];
            $total = $nights * $room->nightly_price_cents;
            $id = DB::table('bookings')->insertGetId(['pet_id'=>$petId,'room_id'=>$roomId,'owner_user_id'=>$ownerUserId,
                'checkin_date'=>$in,'checkout_date'=>$out,'status'=>'reserved','total_cents'=>$total,
                'created_at'=>now(),'updated_at'=>now()]);
            return ['ok'=>true,'id'=>$id,'status'=>'reserved','nights'=>$nights,'total_cents'=>$total,'owner_user_id'=>$ownerUserId];
        });
    }
    public function cancel(int $bookingId): array { // 取消预订：仅 reserved
        return DB::transaction(function() use ($bookingId){
            $this->writeLock('bookings',$bookingId);
            $b = DB::table('bookings')->lockForUpdate()->find($bookingId);
            if (!$b) return ['error'=>'E404','message'=>'订单不存在'];
            if ($b->status !== 'reserved') return ['error'=>'E_STATE','message'=>'只有 reserved 可取消，当前 '.$b->status];
            DB::table('bookings')->where('id',$bookingId)->update(['status'=>'cancelled','total_cents'=>0,'updated_at'=>now()]);
            return ['ok'=>true,'status'=>'cancelled'];
        });
    }
    public function checkin(int $bookingId): array { // 入住登记：状态、日期未过期、全程每晚容量三校验，事务行锁防并发超容量
        return DB::transaction(function() use ($bookingId){
            $this->writeLock('bookings',$bookingId);
            $b = DB::table('bookings')->lockForUpdate()->find($bookingId);
            if (!$b) return ['error'=>'E404','message'=>'订单不存在'];
            if ($b->status !== 'reserved') return ['error'=>'E_STATE','message'=>'只有 reserved 可入住'];
            if ($b->checkout_date <= date('Y-m-d')) return ['error'=>'E_RANGE','message'=>'寄养期已结束，不可入住'];
            $capacity = DB::table('rooms')->where('id',$b->room_id)->value('capacity');
            if ($this->peakUsed($b->room_id,$b->checkin_date,$b->checkout_date,$bookingId) + 1 > $capacity)
                return ['error'=>'E_CAPACITY','message'=>'房态超容量'];
            DB::table('bookings')->where('id',$bookingId)->update(['status'=>'checked_in','updated_at'=>now()]);
            return ['ok'=>true,'status'=>'checked_in'];
        });
    }
    public function feeding(int $bookingId, string $meal, int $grams): array { // 喂养打卡：同日同餐次防重复
        return DB::transaction(function() use ($bookingId,$meal,$grams){
            $this->writeLock('bookings',$bookingId);
            $b = DB::table('bookings')->lockForUpdate()->find($bookingId);
            if (!$b) return ['error'=>'E404','message'=>'订单不存在'];
            if ($b->status !== 'checked_in') return ['error'=>'E_STATE','message'=>'未入住不可打卡'];
            if (!in_array($meal,['早餐','午餐','晚餐','加餐'])) return ['error'=>'E_RANGE','message'=>'餐次须为早餐/午餐/晚餐/加餐'];
            if ($grams <= 0 || $grams > 1000) return ['error'=>'E_RANGE','message'=>'克数 1-1000'];
            $today = date('Y-m-d');
            if (DB::table('feedings')->where('booking_id',$bookingId)->where('feed_date',$today)->where('meal',$meal)->exists())
                return ['error'=>'E_STATE','message'=>'今日该餐次已打卡，不可重复'];
            $id = DB::table('feedings')->insertGetId(['booking_id'=>$bookingId,'feed_date'=>$today,'meal'=>$meal,'grams'=>$grams,'created_at'=>now(),'updated_at'=>now()]);
            return ['ok'=>true,'id'=>$id];
        });
    }
    public function photo(int $bookingId, string $path, ?string $note): array { // 照片日志：仅入住中，路径白名单拒绝穿越
        if ($err = ApiAuth::photoPathError($path)) return ['error'=>'E_RANGE','message'=>$err];
        if ($note !== null && mb_strlen($note) > 200) return ['error'=>'E_RANGE','message'=>'备注不超过200字'];
        return DB::transaction(function() use ($bookingId,$path,$note){
            $this->writeLock('bookings',$bookingId);
            $b = DB::table('bookings')->lockForUpdate()->find($bookingId);
            if (!$b) return ['error'=>'E404','message'=>'订单不存在'];
            if ($b->status !== 'checked_in') return ['error'=>'E_STATE','message'=>'仅入住中可添加照片日志'];
            $id = DB::table('photo_logs')->insertGetId(['booking_id'=>$bookingId,'path'=>$path,'note'=>$note,'created_at'=>now(),'updated_at'=>now()]);
            return ['ok'=>true,'id'=>$id];
        });
    }
    public function extend(int $bookingId, int $nights): array { // 续住计费：晚数乘房价，续住区间逐晚查档期，事务行锁
        if ($nights < 1 || $nights > 30) return ['error'=>'E_RANGE','message'=>'续住 1-30 晚'];
        return DB::transaction(function() use ($bookingId,$nights){
            $this->writeLock('bookings',$bookingId);
            $b = DB::table('bookings')->lockForUpdate()->find($bookingId);
            if (!$b) return ['error'=>'E404','message'=>'订单不存在'];
            if ($b->status !== 'checked_in') return ['error'=>'E_STATE','message'=>'未入住不可续住'];
            $newOut = date('Y-m-d', strtotime($b->checkout_date.' +'.$nights.' days'));
            $room = DB::table('rooms')->find($b->room_id);
            if ($this->peakUsed($b->room_id,$b->checkout_date,$newOut,$bookingId) + 1 > $room->capacity)
                return ['error'=>'E_CAPACITY','message'=>'续住区间房态已满，档期冲突'];
            $add = $room->nightly_price_cents * $nights;
            $totalNights = (int)((strtotime($newOut)-strtotime($b->checkin_date))/86400);
            DB::table('bookings')->where('id',$bookingId)
                ->update(['checkout_date'=>$newOut,'total_cents'=>$totalNights*$room->nightly_price_cents,'updated_at'=>now()]);
            return ['ok'=>true,'checkout_date'=>$newOut,'added_cents'=>$add];
        });
    }
    public function checkout(int $bookingId): array { // 离店结算：总晚数乘房价
        return DB::transaction(function() use ($bookingId){
            $this->writeLock('bookings',$bookingId);
            $b = DB::table('bookings')->lockForUpdate()->find($bookingId);
            if (!$b) return ['error'=>'E404','message'=>'订单不存在'];
            if ($b->status !== 'checked_in') return ['error'=>'E_STATE','message'=>'未入住不可结算'];
            $nights = max(1,(int)((strtotime($b->checkout_date)-strtotime($b->checkin_date))/86400));
            $price = DB::table('rooms')->where('id',$b->room_id)->value('nightly_price_cents');
            $total = $nights*$price;
            DB::table('bookings')->where('id',$bookingId)->update(['status'=>'checked_out','total_cents'=>$total,'updated_at'=>now()]);
            return ['ok'=>true,'status'=>'checked_out','nights'=>$nights,'total_cents'=>$total];
        });
    }
}
