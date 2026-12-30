<?php
namespace Tests\Feature;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;
class DomainTest extends TestCase {
    use RefreshDatabase;
    protected function setUp(): void { parent::setUp(); $this->seed(); }

    private function asRole(string $email) {
        $token = $this->postJson('/api/auth/login',['email'=>$email,'password'=>'demo1234'])
            ->assertOk()->json('token');
        return $this->withHeader('Authorization','Bearer '.$token);
    }

    private function staff() { return $this->asRole('staff@demo.local'); }
    public function test_seed_counts_and_consistency(): void {
        $this->assertSame(150, DB::table('pets')->count());
        $this->assertSame(40, DB::table('rooms')->count());
        $this->assertSame(190, DB::table('bookings')->count());
        $this->assertSame(760, DB::table('feedings')->count());
        $this->assertSame(120, DB::table('photo_logs')->count());
        $this->assertGreaterThan(0, DB::table('bookings')->where('status','cancelled')->count());
        $this->assertSame(0, DB::table('bookings')->whereIn('status',['reserved','checked_in','checked_out'])
            ->where('total_cents',0)->count());
        $this->assertSame(0, DB::table('feedings')->join('bookings','bookings.id','=','feedings.booking_id')
            ->whereNotIn('bookings.status',['checked_in','checked_out'])->count());
    }
    public function test_calendar(): void {
        $res = $this->staff()->getJson('/api/calendar?date='.date('Y-m-d'))->assertOk()->json();
        $this->assertCount(40,$res);
        foreach($res as $r) $this->assertSame(max(0,$r['capacity']-$r['used']), $r['free']);
        fwrite(STDOUT,"\nPASS 房态日历\n");
    }
    public function test_checkin_create_and_cancel(): void {
        $id = DB::table('bookings')->where('status','reserved')->value('id');
        $this->staff()->postJson("/api/bookings/$id/checkin")->assertOk()->assertJsonPath('status','checked_in');
        $this->staff()->postJson("/api/bookings/$id/checkin")->assertStatus(422);
        $new = $this->asRole('customer@demo.local')->postJson('/api/bookings',
            ['pet_id'=>1,'room_id'=>1,'checkin_date'=>date('Y-m-d',strtotime('+30 days')),
             'checkout_date'=>date('Y-m-d',strtotime('+32 days'))])->assertOk()->json();
        $this->assertGreaterThan(0,$new['total_cents']);
        $this->asRole('customer@demo.local')->postJson("/api/bookings/{$new['id']}/cancel")->assertOk()
            ->assertJsonPath('status','cancelled');
        fwrite(STDOUT,"\nPASS 入住登记\nPASS 新建与取消预订\n");
    }
    public function test_regression(): void {
        $id = DB::table('bookings')->where('status','checked_in')->value('id');
        $this->staff()->postJson("/api/bookings/$id/feeding",['meal'=>'早餐','grams'=>120])->assertOk();
        $this->staff()->postJson("/api/bookings/$id/photo",['path'=>'photos/a.jpg'])->assertOk();
        $ext = $this->staff()->postJson("/api/bookings/$id/extend",['nights'=>2])->assertOk()->json();
        $this->assertGreaterThan(0,$ext['added_cents']);
        $out = $this->staff()->postJson("/api/bookings/$id/checkout")->assertOk()->json();
        $this->assertSame('checked_out',$out['status']);
        $this->staff()->getJson('/api/bookings?per_page=5&status=checked_out')->assertOk()->assertJsonPath('per_page',5);
        fwrite(STDOUT,"\nPASS regression\n");
    }
}
