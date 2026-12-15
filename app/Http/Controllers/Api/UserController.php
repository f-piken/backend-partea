<?php
namespace App\Http\Controllers\Api;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Spatie\Permission\Models\Role;

class UserController extends Controller {
 private function actor(Request $request): User { $u=$request->user(); abort_unless($u && $u->can('users.manage'),403,'Anda tidak memiliki izin mengelola pengguna.'); return $u; }
 private function rank(User $user): int { return (int) $user->roles()->max('level'); }
 private function assertCanManage(User $actor, User $target): void {
  abort_if($actor->is($target),403,'Anda tidak dapat mengubah data otoritas akun sendiri melalui halaman ini.');
  abort_unless($this->rank($actor)>$this->rank($target),403,'Anda hanya dapat mengelola pengguna dengan otoritas lebih rendah.');
 }
 private function allowedRoles(User $actor): array {
  return Role::query()->where('guard_name','web')->where('level','<',$this->rank($actor))->orderByDesc('level')->pluck('name')->all();
 }
 public function index(Request $request) {
  $actor=$this->actor($request); $rank=$this->rank($actor);
  $users=User::with('roles')->orderBy('name')->get()->map(function(User $u) use($actor,$rank) {
   $role=$u->getRoleNames()->first();
   return ['id'=>$u->id,'name'=>$u->name,'username'=>$u->username,'email'=>$u->email,'phone'=>$u->phone,'outlet'=>$u->outlet,'role'=>$role,'status'=>$u->is_active?'Aktif':'Nonaktif','is_active'=>$u->is_active,'can_manage'=>!$actor->is($u) && $rank>$this->rank($u)];
  });
  return response()->json(['data'=>$users,'roles'=>$this->allowedRoles($actor),'outlets'=>\App\Models\Outlet::orderBy('name')->pluck('name')->prepend('Semua Outlet')->values()]);
 }
 public function store(Request $request) {
  $actor=$this->actor($request);
  $data=$request->validate(['name'=>'required|string|max:150','username'=>'required|string|max:50|alpha_dash|unique:users,username','email'=>'required|email|max:255|unique:users,email','password'=>'required|string|min:8|confirmed','role'=>'required|string','outlet'=>'required|string|max:150','is_active'=>'sometimes|boolean']);
  abort_unless(in_array($data['role'],$this->allowedRoles($actor),true),403,'Anda tidak dapat memberikan role dengan otoritas setara atau lebih tinggi.');
  $user=DB::transaction(function() use($data) { $u=User::create(['name'=>$data['name'],'username'=>$data['username'],'email'=>$data['email'],'password'=>Hash::make($data['password']),'outlet'=>$data['outlet'],'is_active'=>$data['is_active']??true]); $u->syncRoles([$data['role']]); return $u; });
  return response()->json(['message'=>'Pengguna berhasil dibuat.','user'=>$this->serialize($user)],201);
 }
 public function update(Request $request, User $user) {
  $actor=$this->actor($request); $this->assertCanManage($actor,$user);
  $data=$request->validate(['name'=>'sometimes|required|string|max:150','username'=>['sometimes','required','string','max:50','alpha_dash',Rule::unique('users','username')->ignore($user->id)],'email'=>['sometimes','required','email','max:255',Rule::unique('users','email')->ignore($user->id)],'phone'=>'nullable|string|max:30','outlet'=>'sometimes|required|string|max:150','role'=>'sometimes|required|string','is_active'=>'sometimes|boolean','password'=>'nullable|string|min:8|confirmed']);
  if(isset($data['role'])) abort_unless(in_array($data['role'],$this->allowedRoles($actor),true),403,'Anda tidak dapat menetapkan role dengan otoritas setara atau lebih tinggi.');
  if(array_key_exists('is_active',$data) && ! $data['is_active']) abort_if($user->id===$actor->id,422,'Anda tidak dapat menonaktifkan akun sendiri.');
  DB::transaction(function() use($user,$data) { $role=$data['role']??null; unset($data['role']); if(!empty($data['password'])) { $data['password']=Hash::make($data['password']); $user->tokens()->delete(); } else unset($data['password']); $user->fill($data)->save(); if($role) $user->syncRoles([$role]); if(array_key_exists('is_active',$data) && ! $data['is_active']) $user->tokens()->delete(); });
  return response()->json(['message'=>'Pengguna berhasil diperbarui.','user'=>$this->serialize($user->fresh())]);
 }
 public function destroy(Request $request, User $user) {
  $actor=$this->actor($request); $this->assertCanManage($actor,$user);
  abort_if($user->id===$actor->id,422,'Akun yang sedang digunakan tidak dapat dihapus.');
  $user->tokens()->delete(); $user->delete(); return response()->json(['message'=>'Pengguna berhasil dihapus.']);
 }
 private function serialize(User $u): array { return ['id'=>$u->id,'name'=>$u->name,'username'=>$u->username,'email'=>$u->email,'phone'=>$u->phone,'outlet'=>$u->outlet,'role'=>$u->getRoleNames()->first(),'status'=>$u->is_active?'Aktif':'Nonaktif','is_active'=>$u->is_active]; }
}
