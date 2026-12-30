<?php
namespace Tests\Feature;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;
class AuthBoundaryTest extends TestCase {
    use RefreshDatabase;
    protected function setUp(): void { parent::setUp(); $this->seed(); }

    private function asRole(string $email) {
        $token = $this->postJson('/api/auth/login',['email'=>$email,'password'=>'demo1234'])
            ->assertOk()->json('token');
        return $this->withHeader('Authorization','Bearer '.$token);
    }

    public function test_guest_and_fake_role_rejected(): void {
        $id = DB::table('bookings')->where('status','reserved')->value('id');
        $this->getJson('/api/bookings')->assertStatus(401);
        $this->getJson("/api/bookings/$id")->assertStatus(401);
        $this->getJson('/api/calendar')->assertStatus(401);
        $this->withHeader('X-Role','admin')->getJson('/api/bookings')->assertStatus(401);
        $this->withHeader('X-Role','staff')->postJson("/api/bookings/$id/checkin")->assertStatus(401);
        $this->withHeader('Authorization','Bearer fake-token')->postJson("/api/bookings/$id/checkin")->assertStatus(401);
        fwrite(STDOUT,"\nPASS guest/fake admin 401\n");
    }
    public function test_role_binding(): void {
        $this->postJson('/api/auth/login',['email'=>'staff@demo.local','password'=>'wrong'])->assertStatus(401);
        $id = DB::table('bookings')->where('status','reserved')->value('id');
        $this->asRole('customer@demo.local')->postJson("/api/bookings/$id/checkin")->assertStatus(403);
        // 新建/取消归 customer（admin 代办），staff 服务端直接 403，不只靠前端禁用。
        $this->asRole('staff@demo.local')->postJson('/api/bookings',
            ['pet_id'=>1,'room_id'=>1,'checkin_date'=>date('Y-m-d',strtotime('+30 days')),
             'checkout_date'=>date('Y-m-d',strtotime('+32 days'))])->assertStatus(403);
        $this->asRole('staff@demo.local')->postJson("/api/bookings/$id/cancel")->assertStatus(403);
        $this->assertSame('reserved', DB::table('bookings')->where('id',$id)->value('status'));
        $this->asRole('staff@demo.local')->postJson("/api/bookings/$id/checkin")->assertOk();
        $this->assertGreaterThan(0, DB::table('audit_logs')->where('result','403')->count());
        fwrite(STDOUT,"\nPASS 角色绑定与403审计\n");
    }

    public function test_customer_ownership_idor(): void {
        // 种子预订在 customer(3)/customer2(4) 间轮流归属；customer 看/取消他人预订须 404，staff 全量可见。
        $mine = DB::table('bookings')->where('owner_user_id',3)->where('status','reserved')->value('id');
        $theirs = DB::table('bookings')->where('owner_user_id',4)->where('status','reserved')->value('id');
        $this->assertNotNull($mine); $this->assertNotNull($theirs);
        $cust = $this->asRole('customer@demo.local');
        $cust->getJson("/api/bookings/$mine")->assertOk();
        $this->asRole('customer@demo.local')->getJson("/api/bookings/$theirs")->assertStatus(404);
        $this->asRole('customer@demo.local')->postJson("/api/bookings/$theirs/cancel")->assertStatus(404);
        $this->assertSame('reserved', DB::table('bookings')->where('id',$theirs)->value('status'));
        $list = $this->asRole('customer@demo.local')->getJson('/api/bookings?per_page=1')->assertOk()->json();
        $this->assertSame(DB::table('bookings')->where('owner_user_id',3)->count(), $list['total']);
        $this->assertLessThan(190, $list['total']);
        $this->staffAll()->getJson("/api/bookings/$theirs")->assertOk();
        fwrite(STDOUT,"\nPASS customer 归属校验 IDOR 404\n");
    }
    private function staffAll() { return $this->asRole('staff@demo.local'); }
    public function test_login_rate_limit(): void {
        for ($i=0;$i<5;$i++)
            $this->postJson('/api/auth/login',['email'=>'probe@demo.local','password'=>'wrong'])->assertStatus(401);
        $this->postJson('/api/auth/login',['email'=>'probe@demo.local','password'=>'wrong'])->assertStatus(429)
            ->assertJsonPath('error','E_RATE_LIMIT');
        fwrite(STDOUT,"\nPASS 登录限流 429\n");
    }
    public function test_sort_and_pagination(): void {
        $page1 = $this->staffAll()->getJson('/api/bookings?sort=total_cents&dir=desc&per_page=5&page=1')->assertOk()->json();
        $page2 = $this->staffAll()->getJson('/api/bookings?sort=total_cents&dir=desc&per_page=5&page=2')->assertOk()->json();
        $this->assertSame(5, $page1['per_page']); $this->assertSame(2, $page2['current_page']);
        $this->assertGreaterThanOrEqual($page1['data'][4]['total_cents'], $page1['data'][0]['total_cents']);
        $this->assertGreaterThanOrEqual($page2['data'][0]['total_cents'], $page1['data'][4]['total_cents']);
        $this->assertNotSame($page1['data'][0]['id'], $page2['data'][0]['id']);
        $this->staffAll()->getJson('/api/bookings?dir=sideways')->assertStatus(422);
        $this->staffAll()->getJson('/api/bookings?page=1.9')->assertStatus(422);
        fwrite(STDOUT,"\nPASS 排序与分页\n");
    }
}
