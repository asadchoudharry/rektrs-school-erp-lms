<?php

namespace App\Domain\Cafeteria\Actions;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\Cafeteria\Models\CafeteriaOrder;
use App\Domain\Cafeteria\Models\Menu;
use App\Domain\Cafeteria\Models\MenuItem;
use App\Domain\ControlPlane\Models\AuditEvent;
use App\Domain\Finance\Actions\PostFamilyInvoice;
use App\Domain\Finance\Models\FamilyAccount;
use App\Domain\Sis\Models\Student;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
final class PlaceCafeteriaOrder {
 /** @param array<string,mixed> $input @return array{order:CafeteriaOrder,replayed:bool} */
 public function handle(User $actor,array $input,string $key,PostFamilyInvoice $invoices):array {
  Gate::forUser($actor)->authorize('cafeteria.orders.create');
  if(strlen($key)<16||strlen($key)>180) throw ValidationException::withMessages(['idempotency_key'=>'A valid idempotency key is required.']);
  $ctx=app(TenantContext::class); $scope=['tenant_id'=>$ctx->tenantId(),'institution_id'=>$ctx->institutionId(),'campus_id'=>$ctx->campusId()];
  if(!is_string($scope['institution_id'])||!is_string($scope['campus_id'])) throw ValidationException::withMessages(['context'=>'Institution and campus context are required.']);
  $d=validator($input,['student_id'=>['required','uuid'],'menu_id'=>['required','uuid'],'number_sequence_id'=>['required','uuid'],'period_key'=>['required','regex:/^[0-9A-Z_.-]{4,24}$/'],'issued_on'=>['required','date_format:Y-m-d'],'due_on'=>['required','date_format:Y-m-d','after_or_equal:issued_on'],'items'=>['required','array','min:1','max:50'],'items.*.menu_item_id'=>['required','uuid','distinct:strict'],'items.*.quantity'=>['required','integer','min:1','max:1000'],'tenant_id'=>['prohibited'],'institution_id'=>['prohibited'],'campus_id'=>['prohibited'],'family_account_id'=>['prohibited'],'finance_document_id'=>['prohibited'],'total_minor'=>['prohibited'],'currency'=>['prohibited']])->validate();
  usort($d['items'],fn(array $a,array $b):int=>strcmp($a['menu_item_id'],$b['menu_item_id']));
  $hash=hash('sha256',implode('|',['cafeteria.order.place',...array_values($scope),$key]));
        $fp = hash('sha256', json_encode(['scope' => $scope, 'actor' => (string) $actor->getKey(), 'input' => $d], JSON_THROW_ON_ERROR));
  return DB::transaction(function()use($actor,$invoices,$scope,$d,$hash,$fp):array{
   DB::select('SELECT pg_advisory_xact_lock(hashtextextended(?,0))',['cafeteria-order:'.$hash]);
   $old=CafeteriaOrder::query()->where('institution_id',$scope['institution_id'])->where('campus_id',$scope['campus_id'])->where('request_key_hash',$hash)->lockForUpdate()->first();
   if($old){if(!hash_equals($old->request_fingerprint,$fp))throw ValidationException::withMessages(['idempotency_key'=>'Order replay payload differs.']);return ['order'=>$old->load('lines','serviceEvents'),'replayed'=>true];}
   $menu=Menu::query()->where('institution_id',$scope['institution_id'])->where('campus_id',$scope['campus_id'])->where('status','active')->lockForUpdate()->find($d['menu_id']);
   if(!$menu)throw ValidationException::withMessages(['menu_id'=>'Select an active campus menu.']);
   $student=Student::query()->where('institution_id',$scope['institution_id'])->where('status','active')->lockForUpdate()->find($d['student_id']);
   if(!$student||!is_string($student->household_id))throw ValidationException::withMessages(['student_id'=>'Select an active student with a family account.']);
   $currency=DB::table('tenants')->where('id',$scope['tenant_id'])->value('currency');
   if(!is_string($currency)||preg_match('/^[A-Z]{3}$/D',$currency)!==1)throw ValidationException::withMessages(['currency'=>'Tenant finance currency is not configured.']);
   $account=FamilyAccount::query()->where('institution_id',$scope['institution_id'])->where('household_id',$student->household_id)->where('currency',$currency)->where('status','active')->lockForUpdate()->first();
   if(!$account)throw ValidationException::withMessages(['family_account'=>'No active family finance account exists for this student.']);
   $items=MenuItem::query()->where('institution_id',$scope['institution_id'])->where('campus_id',$scope['campus_id'])->where('menu_id',$menu->getKey())->where('status','active')->whereIn('id',array_column($d['items'],'menu_item_id'))->orderBy('id')->lockForUpdate()->get()->keyBy('id');
   if($items->count()!==count($d['items']))throw ValidationException::withMessages(['items'=>'Every item must be active and belong to the selected menu.']);
   $lines=[];$snapshots=[];$total=0;
   foreach($d['items'] as $sel){$item=$items->get($sel['menu_item_id']);$qty=(int)$sel['quantity'];$unit=(int)$item->price_minor;if($unit>0&&$qty>intdiv(PHP_INT_MAX,$unit))throw ValidationException::withMessages(['items'=>'Order total overflow.']);$line=$unit*$qty;if($total>PHP_INT_MAX-$line)throw ValidationException::withMessages(['items'=>'Order total overflow.']);$total+=$line;$snapshots[]=['menu_item_id'=>$item->getKey(),'item_name'=>$item->name,'quantity'=>$qty,'unit_price_minor'=>$unit,'line_total_minor'=>$line];$lines[]=['line_code'=>'CAF-'.strtoupper(substr((string)$item->getKey(),0,12)),'description'=>'Cafeteria: '.$item->name,'quantity_scaled'=>$qty*100,'unit_amount_minor'=>$unit];}
   if($total<=0)throw ValidationException::withMessages(['items'=>'Order total must be positive.']);
   $invoice=$invoices->handle($actor,$account,['student_id'=>$student->getKey(),'number_sequence_id'=>$d['number_sequence_id'],'period_key'=>$d['period_key'],'currency'=>$currency,'issued_on'=>$d['issued_on'],'due_on'=>$d['due_on'],'lines'=>$lines],'cafeteria:'.$hash);
   $order=CafeteriaOrder::query()->create(['id'=>(string)Str::uuid7(),...$scope,'student_id'=>$student->getKey(),'family_account_id'=>$account->getKey(),'menu_id'=>$menu->getKey(),'finance_document_id'=>$invoice['document']->getKey(),'currency'=>$currency,'total_minor'=>$total,'status'=>'placed','request_key_hash'=>$hash,'request_fingerprint'=>$fp,'created_by'=>$actor->getKey()]);
   foreach($snapshots as $line)$order->lines()->create($line);
   AuditEvent::query()->create(['tenant_id'=>$scope['tenant_id'],'actor_id'=>$actor->getKey(),'action'=>'cafeteria.order.placed','aggregate_type'=>'cafeteria_order','aggregate_id'=>$order->getKey(),'after'=>['finance_document_id'=>$invoice['document']->getKey(),'total_minor'=>$total,'currency'=>$currency],'metadata'=>['request_key_hash'=>$hash],'occurred_at'=>now()]);
   return ['order'=>$order->load('lines','serviceEvents'),'replayed'=>false];
  },attempts:3);
 }
}
