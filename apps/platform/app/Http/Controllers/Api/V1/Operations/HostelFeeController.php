<?php
namespace App\Http\Controllers\Api\V1\Operations;
use App\Domain\Finance\Actions\PostFamilyInvoice;
use App\Domain\Finance\Actions\RecordFamilyPayment;
use App\Domain\Operations\Actions\ManageHostelFees;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
final class HostelFeeController extends Controller {
 private function actor(Request $r):User { $u=$r->user(); abort_unless($u instanceof User,401); return $u; }
 public function index(Request $r,ManageHostelFees $f):JsonResponse { return response()->json($f->schedules($this->actor($r))->orderBy('hostel_code')->paginate(25)); }
 public function configure(Request $r,ManageHostelFees $f):JsonResponse { $i=$r->validate(['hostel_code'=>['required','string','max:80'],'fee_plan_id'=>['required','uuid']]); return response()->json(['data'=>$f->configure($this->actor($r),$i['hostel_code'],$i['fee_plan_id'])],201); }
 public function bill(Request $r,string $allocation,ManageHostelFees $f,PostFamilyInvoice $p):JsonResponse {
  $i=$r->validate(['period_key'=>['required','regex:/^[0-9A-Z_.-]{4,24}$/'],'issued_on'=>['required','date'],'due_on'=>['required','date','after_or_equal:issued_on'],'number_sequence_id'=>['required','uuid']]);
  $k=$r->header('Idempotency-Key'); abort_unless(is_string($k)&&strlen($k)>=16&&strlen($k)<=180,400,'A valid Idempotency-Key is required.');
  $v=$f->bill($this->actor($r),$allocation,$i['period_key'],$i['issued_on'],$i['due_on'],$i['number_sequence_id'],$k,$p);
  return response()->json(['data'=>$v['charge'],'meta'=>['replayed'=>$v['replayed']]],$v['replayed']?200:201);
 }
 public function collect(Request $r,string $charge,ManageHostelFees $f,RecordFamilyPayment $p):JsonResponse {
  $i=$r->validate(['number_sequence_id'=>['required','uuid'],'period_key'=>['required','regex:/^[0-9A-Z_.-]{4,24}$/'],'provider'=>['required','string','max:48'],'provider_reference'=>['nullable','string','max:160'],'channel'=>['required','in:cash,bank,card,cheque,gateway,wallet,offline_proof'],'currency'=>['required','string','size:3'],'amount_minor'=>['required','integer','min:1']]);
  $k=$r->header('Idempotency-Key'); abort_unless(is_string($k)&&strlen($k)>=16&&strlen($k)<=180,400,'A valid Idempotency-Key is required.');
  $v=$f->collect($this->actor($r),$charge,$i,$k,$p); return response()->json(['data'=>$v['payment'],'meta'=>['replayed'=>$v['replayed']]],$v['replayed']?200:201);
 }
}