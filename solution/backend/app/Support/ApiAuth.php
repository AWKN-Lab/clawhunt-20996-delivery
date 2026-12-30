<?php
namespace App\Support;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
// 服务端真鉴权：登录发随机 token，库中只存 sha256 哈希；角色绑定在 app_users 记录上。
// X-Role 等自报请求头一律忽略，不构成任何权限。
class ApiAuth {
    public static function user(Request $r): ?object {
        $h = (string)$r->header('Authorization','');
        if (!preg_match('/^Bearer\s+(.+)$/', $h, $m)) return null;
        $row = DB::table('api_tokens')
            ->join('app_users','app_users.id','=','api_tokens.user_id')
            ->where('api_tokens.token_hash', hash('sha256', trim($m[1])))
            ->select('app_users.id','app_users.name','app_users.email','app_users.role','api_tokens.expires_at')
            ->first();
        if (!$row) return null;
        if ($row->expires_at && strtotime($row->expires_at) < time()) return null;
        return $row;
    }
    public static function audit(string $actor, string $action, string $result): void {
        DB::table('audit_logs')->insert(['actor'=>$actor,'action'=>$action,'result'=>$result,
            'created_at'=>now(),'updated_at'=>now()]);
    }
    // $roles 为空数组表示任意已登录角色。未登录 401，角色不符 403，均写审计。
    public static function guard(Request $r, array $roles, &$user = null) {
        $user = self::user($r);
        $action = $r->method().' '.$r->path();
        if (!$user) {
            self::audit('guest', $action, '401');
            return response()->json(['error'=>'E_UNAUTHENTICATED','message'=>'请先登录'], 401);
        }
        if ($roles && !in_array($user->role, $roles, true)) {
            self::audit($user->email.'('.$user->role.')', $action, '403');
            return response()->json(['error'=>'E_FORBIDDEN','message'=>'当前角色无权执行此操作'], 403);
        }
        if ($r->method() === 'POST') self::audit($user->email.'('.$user->role.')', $action, 'authorized');
        return null;
    }
    // 严格整数：小数（如 1.9）、布尔、非数字字符串一律拒绝，不做强转吞边界。
    public static function strictInt($v): ?int {
        if (is_int($v)) return $v;
        if (is_string($v) && preg_match('/^-?\d+$/', trim($v))) return (int)trim($v);
        return null;
    }
    public static function rangeError(string $msg = '参数须为整数且在允许范围内') {
        return response()->json(['error'=>'E_RANGE','message'=>$msg], 422);
    }
    // 照片路径白名单：只收 photos/ 下的相对图片路径，拒绝穿越、绝对路径与协议头。
    public static function photoPathError(?string $p): ?string {
        if ($p === null || trim($p) === '' || mb_strlen($p) > 255) return '照片路径必填且不超过255字';
        if (str_contains($p,'..') || str_contains($p,'\\') || str_starts_with($p,'/')
            || preg_match('/^[a-zA-Z][a-zA-Z0-9+.-]*:/', $p))
            return '照片路径不合法，禁止目录穿越与绝对路径';
        if (!preg_match('#^photos/[A-Za-z0-9._/-]+$#', $p)) return '照片路径须位于 photos/ 目录下';
        if (!preg_match('/\.(jpg|jpeg|png|webp)$/i', $p)) return '照片须为 jpg/png/webp';
        return null;
    }
    public static function login(Request $r) {
        $email = $r->input('email'); $password = $r->input('password');
        if (!is_string($email) || !is_string($password) || $email === '' || $password === '')
            return response()->json(['error'=>'E_RANGE','message'=>'邮箱与密码必填'], 422);
        // 登录限流：同邮箱 10 分钟内失败满 5 次后返回 429（计数走审计日志，含不存在账号防枚举爆破）。
        $fails = DB::table('audit_logs')->where('actor',$email)->where('action','POST api/auth/login')
            ->where('result','401')->where('created_at','>=',date('Y-m-d H:i:s',strtotime('-10 minutes')))->count();
        if ($fails >= 5) {
            self::audit($email, 'POST api/auth/login', '429');
            return response()->json(['error'=>'E_RATE_LIMIT','message'=>'登录失败次数过多，请 10 分钟后重试'], 429);
        }
        $u = DB::table('app_users')->where('email', $email)->first();
        if (!$u || !password_verify($password, $u->password_hash)) {
            self::audit($email, 'POST api/auth/login', '401');
            return response()->json(['error'=>'E_UNAUTHENTICATED','message'=>'邮箱或密码错误'], 401);
        }
        $token = bin2hex(random_bytes(32));
        DB::table('api_tokens')->insert(['user_id'=>$u->id,'token_hash'=>hash('sha256',$token),
            'expires_at'=>date('Y-m-d H:i:s', strtotime('+7 days')),
            'created_at'=>now(),'updated_at'=>now()]);
        self::audit($u->email.'('.$u->role.')', 'POST api/auth/login', 'ok');
        return response()->json(['ok'=>true,'token'=>$token,
            'user'=>['id'=>$u->id,'name'=>$u->name,'email'=>$u->email,'role'=>$u->role]]);
    }
    public static function me(Request $r) {
        if ($g = self::guard($r, [], $u)) return $g;
        return response()->json(['ok'=>true,'user'=>['id'=>$u->id,'name'=>$u->name,'email'=>$u->email,'role'=>$u->role]]);
    }
    public static function logout(Request $r) {
        if ($g = self::guard($r, [], $u)) return $g;
        $h = (string)$r->header('Authorization','');
        if (preg_match('/^Bearer\s+(.+)$/', $h, $m))
            DB::table('api_tokens')->where('token_hash', hash('sha256', trim($m[1])))->delete();
        return response()->json(['ok'=>true]);
    }
    // 列表通用参数：sort 白名单、dir asc/desc、per_page 严格整数 1-100、page 严格整数。
    public static function listParams(Request $r, array $sortWhitelist): ?array {
        $sort = (string)$r->query('sort','id');
        if (!in_array($sort, $sortWhitelist, true)) return null;
        $dir = (string)$r->query('dir','asc');
        if (!in_array($dir, ['asc','desc'], true)) return null;
        $per = self::strictInt($r->query('per_page', 20));
        if ($per === null || $per < 1 || $per > 100) return null;
        $page = self::strictInt($r->query('page', 1));
        if ($page === null || $page < 1 || $page > 10000) return null;
        return [$sort, $per, $dir];
    }
    // 归属校验：customer 只能看/操作自己名下预订；staff/admin 全量。
    public static function canAccessBooking(object $user, object $booking): bool {
        if ($user->role !== 'customer') return true;
        return isset($booking->owner_user_id) && (int)$booking->owner_user_id === (int)$user->id;
    }
}
