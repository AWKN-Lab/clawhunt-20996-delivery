<?php
namespace App\Http\Controllers;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use App\Services\DomainService;
use App\Support\ApiAuth;
class DomainController extends Controller {
    public function login(Request $r){ return ApiAuth::login($r); }
    public function me(Request $r){ return ApiAuth::me($r); }
    public function logout(Request $r){ return ApiAuth::logout($r); }
    private function listTable(Request $r,string $table,array $sorts){
        if ($g = ApiAuth::guard($r, [], $u)) return $g;
        $lp = ApiAuth::listParams($r,$sorts); if (!$lp) return ApiAuth::rangeError();
        $q = DB::table($table);
        if ($table === 'feedings' && $u->role === 'customer')
            $q->join('bookings','bookings.id','=','feedings.booking_id')
              ->where('bookings.owner_user_id',$u->id)->select('feedings.*');
        return response()->json($q->orderBy($table.'.'.$lp[0],$lp[2])->paginate($lp[1]));
    }
    public function pets(Request $r){ return $this->listTable($r,'pets',['id','weight_grams']); }
    public function rooms(Request $r){ return $this->listTable($r,'rooms',['id','nightly_price_cents']); }
    public function feedings(Request $r){ return $this->listTable($r,'feedings',['id','feed_date']); }
    public function calendar(Request $r){
        if ($g = ApiAuth::guard($r, [])) return $g;
        $date = $r->query('date', date('Y-m-d'));
        if (!is_string($date)) return ApiAuth::rangeError('日期须为 Y-m-d');
        $res = app(DomainService::class)->calendar($date);
        return response()->json($res, isset($res['error'])?422:200);
    }
    public function index(Request $r){
        if ($g = ApiAuth::guard($r, [], $u)) return $g;
        $lp = ApiAuth::listParams($r,['id','checkin_date','total_cents']); if (!$lp) return ApiAuth::rangeError();
        $q = DB::table('bookings');
        if ($u->role === 'customer') $q->where('owner_user_id',$u->id); // customer 只看自己预订
        if ($r->query('status')) $q->where('status',$r->query('status'));
        return response()->json($q->orderBy($lp[0],$lp[2])->paginate($lp[1]));
    }
    public function show(Request $r,$id){
        if ($g = ApiAuth::guard($r, [], $u)) return $g;
        $bid = ApiAuth::strictInt($id); if ($bid===null) return ApiAuth::rangeError();
        $b = DB::table('bookings')->find($bid);
        if (!$b || !ApiAuth::canAccessBooking($u,$b)) { // 他人预订对 customer 不可见（404 防枚举）
            if ($b) ApiAuth::audit($u->email.'('.$u->role.')','GET '.$r->path(),'404-idor');
            return response()->json(['error'=>'E404'],404);
        }
        return response()->json(['booking'=>$b,
            'pet'=>DB::table('pets')->find($b->pet_id),
            'room'=>DB::table('rooms')->find($b->room_id),
            'feedings'=>DB::table('feedings')->where('booking_id',$bid)->get(),
            'photos'=>DB::table('photo_logs')->where('booking_id',$bid)->get()]);
    }
    public function store(Request $r){
        if ($g = ApiAuth::guard($r, ['admin','customer'], $u)) return $g;
        $pet = ApiAuth::strictInt($r->input('pet_id'));
        $room = ApiAuth::strictInt($r->input('room_id'));
        if ($pet===null||$room===null) return ApiAuth::rangeError('宠物与房间须为整数编号');
        $in = $r->input('checkin_date'); $out = $r->input('checkout_date');
        if (!is_string($in)||!is_string($out)) return ApiAuth::rangeError('入住与离店日期须为 Y-m-d');
        $res = app(DomainService::class)->createBooking($pet,$room,$in,$out,(int)$u->id);
        return response()->json($res, isset($res['error'])?422:200);
    }
    private function act(Request $r,$id,callable $fn){
        if ($g = ApiAuth::guard($r, ['admin','staff'])) return $g;
        $bid = ApiAuth::strictInt($id); if ($bid===null) return ApiAuth::rangeError();
        $res = $fn($bid);
        return response()->json($res, isset($res['error'])?422:200);
    }
    public function checkin(Request $r,$id){ return $this->act($r,$id,fn($b)=>app(DomainService::class)->checkin($b)); }
    public function cancel(Request $r,$id){
        if ($g = ApiAuth::guard($r, ['admin','customer'], $u)) return $g;
        $bid = ApiAuth::strictInt($id); if ($bid===null) return ApiAuth::rangeError();
        $b = DB::table('bookings')->find($bid);
        if ($b && !ApiAuth::canAccessBooking($u,$b)) {
            ApiAuth::audit($u->email.'('.$u->role.')','POST '.$r->path(),'404-idor');
            return response()->json(['error'=>'E404'],404);
        }
        $res = app(DomainService::class)->cancel($bid);
        return response()->json($res, isset($res['error'])?422:200);
    }
    public function checkout(Request $r,$id){ return $this->act($r,$id,fn($b)=>app(DomainService::class)->checkout($b)); }
    public function feeding(Request $r,$id){
        $grams = ApiAuth::strictInt($r->input('grams',100));
        if ($grams===null) return ApiAuth::rangeError('克数须为整数，小数不接受');
        $meal = $r->input('meal','早餐');
        if (!is_string($meal)) return ApiAuth::rangeError('餐次须为文本');
        return $this->act($r,$id,fn($b)=>app(DomainService::class)->feeding($b,$meal,$grams));
    }
    public function photo(Request $r,$id){
        $path = $r->input('path','');
        if (!is_string($path)) return ApiAuth::rangeError('照片路径必填');
        $note = $r->input('note');
        if ($note !== null && !is_string($note)) return ApiAuth::rangeError('备注须为文本');
        return $this->act($r,$id,fn($b)=>app(DomainService::class)->photo($b,$path,$note));
    }
    public function extend(Request $r,$id){
        $nights = ApiAuth::strictInt($r->input('nights',1));
        if ($nights===null) return ApiAuth::rangeError('续住晚数须为整数，小数不接受');
        return $this->act($r,$id,fn($b)=>app(DomainService::class)->extend($b,$nights));
    }
}
