<?php
use App\Contracts\Tenancy\TenantContext;
use Tests\TestCase;
use App\Domain\Finance\Models\FamilyAccount;
use App\Domain\Sis\Models\Student;
use App\Support\Tenancy\PostgresTenantScope;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
uses(RefreshDatabase::class);
/** @return array<string,mixed> */
function cafeteriaOrderFixture(TestCase $test, string $label):array {
 $r=runtimeTenantContext($label);$session=(string)Str::uuid7();DB::table('academic_sessions')->insert(['id'=>$session,'tenant_id'=>$r['tenant_id'],'institution_id'=>$r['institution_id'],'campus_id'=>$r['campus_id'],'code'=>'2026-27','name'=>'Academic Session 2026-27','starts_on'=>'2026-08-01','ends_on'=>'2027-06-30','status'=>'active','is_current'=>true,'created_at'=>now(),'updated_at'=>now()]);
 app(PostgresTenantScope::class)->activate($r['tenant_id']);app(TenantContext::class)->initialize(tenantId:$r['tenant_id'],institutionId:$r['institution_id'],campusId:$r['campus_id'],academicSessionId:$session);$r['headers']['X-Academic-Session-ID']=$session;
 $house=(string)Str::uuid7();DB::table('households')->insert(['id'=>$house,'tenant_id'=>$r['tenant_id'],'institution_id'=>$r['institution_id'],'household_number'=>'HH-'.substr($house,0,8),'display_name'=>'Synthetic Family','status'=>'active','created_at'=>now(),'updated_at'=>now()]);
 $student=Student::query()->create(['institution_id'=>$r['institution_id'],'household_id'=>$house,'student_number'=>'CAF-'.substr((string)Str::uuid7(),0,8),'given_name'=>'Synthetic','admitted_on'=>'2026-08-01','status'=>'active']);
 $account=FamilyAccount::query()->create(['institution_id'=>$r['institution_id'],'household_id'=>$house,'account_number'=>'FAM-'.substr((string)Str::uuid7(),0,8),'currency'=>'PKR','status'=>'active','credit_limit_minor'=>0]);
 $seq=(string)Str::uuid7();DB::table('tenant_number_sequences')->insert(['id'=>$seq,'tenant_id'=>$r['tenant_id'],'sequence_key_hash'=>hash('sha256',$label.'-invoice'),'sequence_code'=>'FINANCE_INVOICE','scope_type'=>'institution','scope_id'=>$r['institution_id'],'reset_policy'=>'never','format_pattern'=>'INV-{period}-{number}','next_value'=>1,'padding_width'=>5,'version'=>1,'status'=>'active','created_at'=>now(),'updated_at'=>now()]);
 $menu=$test->postJson('/api/v1/cafeteria/menus',['name'=>'Lunch','request_key'=>(string)Str::uuid7()],$r['headers'])->assertCreated()->json('data.id');
 $item=$test->postJson('/api/v1/cafeteria/menu-items',['menu_id'=>$menu,'name'=>'Rice meal','price_minor'=>12500,'request_key'=>(string)Str::uuid7()],$r['headers'])->assertCreated()->json('data.id');
 return [...$r,'student'=>$student,'account'=>$account,'sequence'=>$seq,'menu'=>$menu,'item'=>$item];
}
/** @param array<string,mixed> $f */
function cafeteriaOrderPayload(array $f):array{return ['student_id'=>$f['student']->getKey(),'menu_id'=>$f['menu'],'number_sequence_id'=>$f['sequence'],'period_key'=>'2026-27','issued_on'=>'2026-12-10','due_on'=>'2026-12-10','items'=>[['menu_item_id'=>$f['item'],'quantity'=>2]]];}
it('posts cafeteria orders through the existing family invoice and account statement contracts',function():void{$f=cafeteriaOrderFixture($this, 'cafeteria-order-invoice');$order=$this->withHeaders([...$f['headers'],'Idempotency-Key'=>'cafeteria-order-invoice-0001'])->postJson('/api/v1/cafeteria/orders',cafeteriaOrderPayload($f))->assertCreated()->assertJsonPath('data.total_minor',25000)->json('data');app(PostgresTenantScope::class)->activate($f['tenant_id']);
 expect(DB::table('finance_documents')->where('id',$order['finance_document_id'])->exists())->toBeTrue()->and(DB::table('finance_ledger_entries')->where('finance_document_id',$order['finance_document_id'])->where('entry_type','charge')->exists())->toBeTrue();$this->getJson('/api/v1/finance/family-accounts/'.$f['account']->getKey(),$f['headers'])->assertOk()->assertJsonPath('data.attributes.documents.0.id',$order['finance_document_id']);});
it('replays an order without creating another invoice',function():void{$f=cafeteriaOrderFixture($this, 'cafeteria-order-replay');$h=[...$f['headers'],'Idempotency-Key'=>'cafeteria-order-replay-0001'];$id=$this->postJson('/api/v1/cafeteria/orders',cafeteriaOrderPayload($f),$h)->assertCreated()->json('data.id');$this->postJson('/api/v1/cafeteria/orders',cafeteriaOrderPayload($f),$h)->assertOk()->assertJsonPath('data.id',$id)->assertJsonPath('meta.replayed',true);app(PostgresTenantScope::class)->activate($f['tenant_id']);
 expect(DB::table('cafeteria_orders')->count())->toBe(1)->and(DB::table('finance_documents')->count())->toBe(1);});
it('rejects invalid menu items before creating a finance invoice',function():void{$f=cafeteriaOrderFixture($this, 'cafeteria-order-invalid');$this->withHeaders([...$f['headers'],'Idempotency-Key'=>'cafeteria-order-invalid-0001'])->postJson('/api/v1/cafeteria/orders',[...cafeteriaOrderPayload($f),'items'=>[['menu_item_id'=>(string)Str::uuid7(),'quantity'=>1]]])->assertUnprocessable()->assertJsonValidationErrors('items');app(PostgresTenantScope::class)->activate($f['tenant_id']);
 expect(DB::table('finance_documents')->count())->toBe(0);});
it('records scan and serve exactly once',function():void{$f=cafeteriaOrderFixture($this, 'cafeteria-order-serve');$id=$this->withHeaders([...$f['headers'],'Idempotency-Key'=>'cafeteria-order-serve-order-0001'])->postJson('/api/v1/cafeteria/orders',cafeteriaOrderPayload($f))->assertCreated()->json('data.id');$h=[...$f['headers'],'Idempotency-Key'=>'cafeteria-service-event-0000001'];$event=$this->postJson("/api/v1/cafeteria/orders/{$id}/serve",[],$h)->assertCreated()->json('data.id');$this->postJson("/api/v1/cafeteria/orders/{$id}/serve",[],$h)->assertOk()->assertJsonPath('data.id',$event)->assertJsonPath('meta.replayed',true);app(PostgresTenantScope::class)->activate($f['tenant_id']);
 expect(DB::table('cafeteria_food_service_events')->count())->toBe(1)->and(DB::table('cafeteria_orders')->where('id',$id)->value('status'))->toBe('served');});
it('does not introduce a parallel wallet or money ledger',function():void{cafeteriaOrderFixture($this, 'cafeteria-no-wallet');expect(DB::getSchemaBuilder()->hasTable('cafeteria_wallets'))->toBeFalse()->and(DB::getSchemaBuilder()->hasTable('cafeteria_money_ledger'))->toBeFalse();});
