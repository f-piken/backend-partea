<?php
namespace App\Http\Middleware;
use Closure;
use Illuminate\Http\Request;
class EnsureActiveUser {
 public function handle(Request $request, Closure $next) {
  $user=$request->user();
  if ($user && ! $user->is_active) {
   $user->tokens()->delete();
   abort(403, 'Akun Anda nonaktif. Hubungi administrator.');
  }
  return $next($request);
 }
}
