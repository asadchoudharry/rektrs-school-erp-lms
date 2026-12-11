<?php

namespace App\Http\Controllers\Api\V1\Cafeteria;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\Cafeteria\Actions\PlaceCafeteriaOrder;
use App\Domain\Cafeteria\Actions\RecordFoodService;
use App\Domain\Cafeteria\Models\CafeteriaOrder;
use App\Domain\Finance\Actions\PostFamilyInvoice;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\Response;
final class CafeteriaOrderController extends Controller {
 public function index(Request $r):JsonResponse {Gate::forUser($r->user())->authorize('cafeteria.orders.read');$c=app(TenantContext::class);abort_unless(is_string($c->institutionId())&&is_string($c->campusId()),422);return response()->json(CafeteriaOrder::query()->where('institution_id',$c->institutionId())->where('campus_id',$c->campusId())->with('lines','serviceEvents')->orderByDesc('created_at')->paginate(min(100,max(1,(int)$r->query('per_page',25)))));}
 public function show(Request $r,string $order):JsonResponse {Gate::forUser($r->user())->authorize('cafeteria.orders.read');return response()->json(['data'=>$this->scoped($order)->load('lines','serviceEvents')]);}
 public function store(Request $r,PlaceCafeteriaOrder $place,PostFamilyInvoice $invoices):JsonResponse {$key=$r->header('Idempotency-Key');abort_unless(is_string($key)&&strlen($key)>=16&&strlen($key)<=180,Response::HTTP_BAD_REQUEST);$actor=$r->user();abort_unless($actor instanceof User,401);$out=$place->handle($actor,$r->all(),$key,$invoices);return response()->json(['data'=>$out['order'],'meta'=>['replayed'=>$out['replayed']]],$out['replayed']?200:201);}
 public function serve(Request $r,string $order,RecordFoodService $service):JsonResponse {$key=$r->header('Idempotency-Key');abort_unless(is_string($key)&&strlen($key)>=16&&strlen($key)<=180,Response::HTTP_BAD_REQUEST);$actor=$r->user();abort_unless($actor instanceof User,401);$out=$service->serve($actor,$this->scoped($order),$key);return response()->json(['data'=>$out['event'],'meta'=>['replayed'=>$out['replayed']]],$out['replayed']?200:201);}
 private function scoped(string $id):CafeteriaOrder {$c=app(TenantContext::class);abort_unless(is_string($c->institutionId())&&is_string($c->campusId()),422);return CafeteriaOrder::query()->where('institution_id',$c->institutionId())->where('campus_id',$c->campusId())->findOrFail($id);}
}
