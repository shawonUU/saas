<?php
namespace App\Http\Middleware;
use App\Services\Authority\Admin\Authorization\AccessControl\AuthorityAccess as AccessService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;
class AuthorityExtraPermission
{
    public function __construct(private AccessService $access) {}
    public function handle(Request $request, Closure $next, string $key): Response
    {
        abort_unless($this->access->extra(Auth::guard('authority')->user(),$key),403);
        return $next($request);
    }
}
