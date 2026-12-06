<?php
namespace App\Http\Controllers\Public\Business\Auth;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\{DB,Schema};

class AdminAuthController extends Controller
{
    public function loginForm(Request $request)
    {
        $business = $request->attributes->get('current_business');
        if (Auth::guard('business_admin')->check() && (int) Auth::guard('business_admin')->user()->business_id === (int) $business->id) return redirect()->route('business.admin.dashboard', ['business' => $business->domain]);
        return view('public.business.auth.login', ['title' => $business->name.' · Admin', 'action' => route('business.admin.login.post', ['business' => $business->domain]), 'registerUrl' => null, 'forgotUrl' => route('business.admin.password.request', ['business' => $business->domain])]);
    }
    public function login(Request $request)
    {
        $business = $request->attributes->get('current_business');
        $data = $request->validate(['email' => ['required', 'email'], 'password' => ['required', 'string']]);
        $oldSession=$request->session()->getId();
        if (Auth::guard('business_admin')->attempt([
            'email' => strtolower(trim($data['email'])), 
            'password' => $data['password'],
            'business_id' => $business->id, 'approval_status' => 'Approved', 'is_active' => true,
        ])) {
            $this->revokePushSession($request,$oldSession);
            $request->session()->regenerate();
            return redirect()->route('business.admin.dashboard', ['business' => $business->domain]);
        }
        return back()->withErrors(['email' => 'Invalid credentials for this business.'])->onlyInput('email');
    }
    private function revokePushSession(Request $request,?string $sessionId=null): void
    {
        try {if(Schema::hasTable('business_push_subscriptions'))DB::table('business_push_subscriptions')->where('session_hash',hash('sha256',$sessionId??$request->session()->getId()))->whereNull('revoked_at')->update(['revoked_at'=>now(),'updated_at'=>now()]);}
        catch(\Throwable $e) {logger()->warning('Notification subscription session revocation failed.');}
        try {if(Schema::hasTable('business_mobile_push_devices'))DB::table('business_mobile_push_devices')->where('session_hash',hash('sha256',$sessionId??$request->session()->getId()))->whereNull('revoked_at')->update(['revoked_at'=>now(),'updated_at'=>now()]);}
        catch(\Throwable $e) {logger()->warning('Mobile notification session revocation failed.');}
    }
    public function logout(Request $request)
    {
        $this->revokePushSession($request);
        Auth::guard('business_admin')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        return redirect()->route('business.admin.login', ['business' => $request->route('business')]);
    }
}
