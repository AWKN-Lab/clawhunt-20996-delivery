<?php
namespace Tests\Feature;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;
class BoundaryTest extends TestCase {
    use RefreshDatabase;
    protected function setUp(): void { parent::setUp(); $this->seed(); }

    private function asRole(string $email) {
        $token = $this->postJson('/api/auth/login',['email'=>$email,'password'=>'demo1234'])
            ->assertOk()->json('token');
        return $this->withHeader('Authorization','Bearer '.$token);
    }

    private function staff() { return $this->asRole('staff@demo.local'); }
    public function test_over_range_rejected(): void {
        $id = DB::table('bookings')->where('status','checked_in')->value('id');
        foreach([0,1001,1.9] as $grams)
            $this->staff()->postJson("/api/bookings/$id/feeding",['meal'=>'加餐','grams'=>$grams])
                ->assertStatus(422)->assertJsonPath('error','E_RANGE');
        $this->staff()->postJson("/api/bookings/$id/feeding",['meal'=>'夜宵','grams'=>100])
            ->assertStatus(422)->assertJsonPath('error','E_RANGE');
        foreach([31,1.9] as $nights)
            $this->staff()->postJson("/api/bookings/$id/extend",['nights'=>$nights])
                ->assertStatus(422)->assertJsonPath('error','E_RANGE');
        foreach(['','../../etc/passwd','/etc/passwd','photos/../../etc/passwd'] as $bad)
            $this->staff()->postJson("/api/bookings/$id/photo",['path'=>$bad])
                ->assertStatus(422)->assertJsonPath('error','E_RANGE');
        $this->staff()->getJson('/api/calendar?date=2026-13-40')->assertStatus(422)
            ->assertJsonPath('error','E_RANGE');
        $this->staff()->postJson('/api/bookings/999999/checkin')->assertStatus(422)
            ->assertJsonPath('error','E404');
        $this->asRole('customer@demo.local')->postJson('/api/bookings',
            ['pet_id'=>1,'room_id'=>1,'checkin_date'=>date('Y-m-d',strtotime('-1 day')),
             'checkout_date'=>date('Y-m-d',strtotime('+2 days'))])
            ->assertStatus(422)->assertJsonPath('error','E_RANGE');
        fwrite(STDOUT,"\nPASS 超额拦截\nPASS 过去日期与路径穿越拦截\n");
    }
    public function test_capacity_and_schedule_conflict(): void {
        $roomId = DB::table('rooms')->insertGetId(['code'=>'CAP1','capacity'=>1,'nightly_price_cents'=>10000,'created_at'=>now(),'updated_at'=>now()]);
        $d = fn($off)=>date('Y-m-d',strtotime('+'.$off.' days'));
        $mk = fn($status,$in,$out)=>DB::table('bookings')->insertGetId(['pet_id'=>1,'room_id'=>$roomId,
            'checkin_date'=>$in,'checkout_date'=>$out,'status'=>$status,'total_cents'=>10000,'created_at'=>now(),'updated_at'=>now()]);
        $inHouse = $mk('checked_in',$d(1),$d(3));
        $waiting = $mk('reserved',$d(2),$d(4));
        $this->staff()->postJson("/api/bookings/$waiting/checkin")->assertStatus(422)
            ->assertJsonPath('error','E_CAPACITY');
        $mk('reserved',$d(3),$d(5));
        $this->staff()->postJson("/api/bookings/$inHouse/extend",['nights'=>1])->assertStatus(422)
            ->assertJsonPath('error','E_CAPACITY');
        $room2 = DB::table('rooms')->insertGetId(['code'=>'CAP2','capacity'=>2,'nightly_price_cents'=>10000,'created_at'=>now(),'updated_at'=>now()]);
        $b2 = DB::table('bookings')->insertGetId(['pet_id'=>1,'room_id'=>$room2,'checkin_date'=>$d(1),
            'checkout_date'=>$d(3),'status'=>'checked_in','total_cents'=>20000,'created_at'=>now(),'updated_at'=>now()]);
        $ext = $this->staff()->postJson("/api/bookings/$b2/extend",['nights'=>2])->assertOk()->json();
        $this->assertSame(20000,$ext['added_cents']);
        $this->assertSame($d(5),$ext['checkout_date']);
        fwrite(STDOUT,"\nPASS 容量上限\nPASS 档期冲突\n");
    }
    public function test_sync_persistence(): void {
        $id = DB::table('bookings')->where('status','checked_in')->value('id');
        $before = DB::table('feedings')->where('booking_id',$id)->count();
        $this->staff()->postJson("/api/bookings/$id/feeding",['meal'=>'晚餐','grams'=>150])->assertOk();
        $this->staff()->postJson("/api/bookings/$id/feeding",['meal'=>'晚餐','grams'=>150])
            ->assertStatus(422)->assertJsonPath('error','E_STATE');
        $this->staff()->postJson("/api/bookings/$id/photo",['path'=>'photos/sync.jpg','note'=>'同步'])->assertOk();
        $show = $this->staff()->getJson("/api/bookings/$id")->assertOk()->json();
        $this->assertSame($before+1,count($show['feedings']));
        $this->assertSame('photos/sync.jpg',$show['photos'][array_key_last($show['photos'])]['path']);
        $b = DB::table('bookings')->find($id);
        $price = DB::table('rooms')->where('id',$b->room_id)->value('nightly_price_cents');
        $nights = max(1,(int)((strtotime($b->checkout_date)-strtotime($b->checkin_date))/86400));
        $out = $this->staff()->postJson("/api/bookings/$id/checkout")->assertOk()->json();
        $this->assertSame($nights*$price,$out['total_cents']);
        $this->staff()->postJson("/api/bookings/$id/photo",['path'=>'photos/late.jpg'])->assertStatus(422);
        $cal = $this->staff()->getJson('/api/calendar?date='.$b->checkin_date)->assertOk()->json();
        $row = collect($cal)->firstWhere('room_id',$b->room_id);
        $this->assertSame(max(0,$row['capacity']-$row['used']),$row['free']);
        fwrite(STDOUT,"\nPASS 数据同步\n");
    }
}
