<?php
namespace Database\Seeders;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
class DatabaseSeeder extends Seeder {
    public function run(): void { DB::transaction(function(){
        foreach([['管理员','admin@demo.local','admin'],['店员小陈','staff@demo.local','staff'],['客户小李','customer@demo.local','customer'],['客户小王','customer2@demo.local','customer']] as $u)
            DB::table('app_users')->insert(['name'=>$u[0],'email'=>$u[1],'password_hash'=>password_hash('demo1234',PASSWORD_BCRYPT,['cost'=>4]),'role'=>$u[2],'created_at'=>now(),'updated_at'=>now()]);
        for($i=1;$i<=150;$i++) DB::table('pets')->insert(['name'=>'宠物'.$i,'species'=>$i%2?'猫':'狗','weight_grams'=>2000+($i*37)%9000,'created_at'=>now(),'updated_at'=>now()]);
        for($i=1;$i<=40;$i++) DB::table('rooms')->insert(['code'=>'R'.str_pad($i,2,'0',STR_PAD_LEFT),'capacity'=>1+$i%3,'nightly_price_cents'=>8000+($i%5)*2000,'created_at'=>now(),'updated_at'=>now()]);
        $price = DB::table('rooms')->pluck('nightly_price_cents','id');
        $cap = DB::table('rooms')->pluck('capacity','id');
        $ownerSeq=0;
        $mk = function(int $pet,int $room,string $in,int $nights,string $status) use ($price,&$ownerSeq){
            $ownerSeq++; $ownerId = $ownerSeq%2 ? 3 : 4; // 种子预订在两位客户间轮流归属，customer 只能看自己那半
            $out = date('Y-m-d',strtotime($in.' +'.$nights.' days'));
            $total = $status==='cancelled' ? 0 : $nights*$price[$room];
            return DB::table('bookings')->insertGetId(['pet_id'=>$pet,'room_id'=>$room,'owner_user_id'=>$ownerId,'checkin_date'=>$in,
                'checkout_date'=>$out,'status'=>$status,'total_cents'=>$total,'created_at'=>now(),'updated_at'=>now()]);
        };
        $d = fn(int $off)=>date('Y-m-d',strtotime(($off>=0?'+':'').$off.' days'));
        $occ = []; // 逐房逐晚占用计数，保证全部订单不超房间容量
        $canFit = function(int $room,int $startOff,int $nights) use (&$occ,$cap): bool {
            for($x=0;$x<$nights;$x++){
                if(($occ[$room][$startOff+$x]??0) >= $cap[$room]) return false;
            }
            return true;
        };
        $pickRoom = function(int $seed,int $startOff,int $nights) use (&$occ,$canFit): int {
            for($step=0;$step<40;$step++){
                $room=(($seed+$step)%40)+1;
                if($canFit($room,$startOff,$nights)){
                    for($x=0;$x<$nights;$x++) $occ[$room][$startOff+$x]=($occ[$room][$startOff+$x]??0)+1;
                    return $room;
                }
            }
            throw new \RuntimeException("No room capacity for offset {$startOff}");
        };

        $feedingTargets = []; // [booking_id, checkin, nights]
        $checkedInIds = [];

        // checked_in 60 笔：覆盖今明后（30 笔 -1..+1，30 笔 0..+2），逐晚严格不超房间容量。
        for($k=0;$k<60;$k++){
            $start = $k<30 ? -1 : 0;
            $room = $pickRoom($k,$start,3);
            $id = $mk(($k%150)+1,$room,$d($start),3,'checked_in');
            $feedingTargets[] = [$id,$d($start),3];
            $checkedInIds[] = $id;
        }

        // reserved 60 笔：分散到未来 1-13 天，确保未来 7 日热力条每日均有真实占用且不超容量。
        $reservedStarts = array_merge(
            array_fill(0,4,1),
            array_fill(0,8,2),
            array_fill(0,10,3),
            array_fill(0,8,4),
            array_fill(0,6,5),
            array_fill(0,6,6),
            [7,7,7,8,8,8,9,9,9,10,10,11,11,12,12,13,13,13]
        );
        foreach($reservedStarts as $k=>$start){
            $nights = $start<=6 ? 3 : (2+($k%2));
            $room = $pickRoom($k*3,$start,$nights);
            $mk((($k+60)%150)+1,$room,$d($start),$nights,'reserved');
        }

        // checked_out 50 笔：过去已离店，逐晚同样不超容量。
        for($k=0;$k<50;$k++){
            $start = -28 + ($k%10);
            $room = $pickRoom($k,$start,4);
            $in = $d($start);
            $id = $mk(($k%150)+1,$room,$in,4,'checked_out');
            $feedingTargets[] = [$id,$in,4];
        }

        // cancelled 20 笔：总价归零。
        for($k=0;$k<20;$k++){
            $mk(($k%150)+1,($k%40)+1,$d(21+($k%7)),2,'cancelled');
        }

        // 喂养 760 条只挂 checked_in(60*3*2=360) + checked_out(50*4*2=400)，同日餐次不重复。
        $meals=['早餐','午餐','晚餐','加餐']; $made=0;
        while($made<760){
            foreach($feedingTargets as [$bid,$in,$nights]){
                for($day=0;$day<$nights && $made<760;$day++){
                    foreach($meals as $mi=>$meal){
                        if($made>=760) break;
                        if(($day+$mi)%2!==0) continue;
                        DB::table('feedings')->insert(['booking_id'=>$bid,
                            'feed_date'=>date('Y-m-d',strtotime($in.' +'.$day.' days')),
                            'meal'=>$meal,'grams'=>50+(($made*13)%200),'created_at'=>now(),'updated_at'=>now()]);
                        $made++;
                    }
                }
                if($made>=760) break;
            }
        }

        // 照片日志：为全部 checked_in 在住订单补齐 photos/ 下 jpg 记录与中文备注，打开详情立即可见。
        $photoNotes = [
            '入园精神状态良好，已安置到位并完成饮水检查',
            '午间互动玩耍活跃，食盆清洁、毛发干爽',
            '傍晚巡检体温与排泄正常，情绪稳定放松',
            '睡前梳理毛发完成，垫料干燥整洁',
        ];
        foreach($checkedInIds as $idx=>$bid){
            $n1 = str_pad(($idx%12)+1,2,'0',STR_PAD_LEFT);
            $n2 = str_pad((($idx+4)%12)+1,2,'0',STR_PAD_LEFT);
            DB::table('photo_logs')->insert([
                ['booking_id'=>$bid,'path'=>"photos/checkin_{$n1}.jpg",'note'=>$photoNotes[$idx%4],'created_at'=>now(),'updated_at'=>now()],
                ['booking_id'=>$bid,'path'=>"photos/daily_{$n2}.jpg",'note'=>$photoNotes[($idx+1)%4],'created_at'=>now(),'updated_at'=>now()],
            ]);
        }
        });
    }
}
