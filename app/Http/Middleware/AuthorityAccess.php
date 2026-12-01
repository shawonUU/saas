<?php
namespace App\Http\Middleware;
use App\Services\Authority\Admin\Authorization\AccessControl\AuthorityAccess as AccessService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;
class AuthorityAccess
{
    public function __construct(private AccessService $access) {}
    public function handle(Request $request, Closure $next, string $module, string $menu, string $child = '-', string $action = 'view'): Response
    {
        abort_unless($this->access->can(Auth::guard('authority')->user(),$module,$menu,$child === '-' ? null : $child,$action),403);
        return $next($request);
    }
}
