<?php
namespace App\Http\Controllers;
use App\Commercial\{CustomerAccess,StatementPdf};
use App\Hosting\HostingPayments;
use App\Models\{CustomerAccount,PlatformAudit};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{Auth,DB};
final class CommercialInvoiceController{
 private function central():void{abort_if(config('remote.mode'),404);}
 public function admin(){
  $this->central();return view('platform.commercial-invoices',['documents'=>DB::table('commercial_invoice_documents')->latest('id')->paginate(25),'enabled'=>config('commercial.non_vat_invoices_enabled')]);
 }
 public function issue(Request $r,CustomerAccess $access){
  $this->central();abort_unless(config('commercial.non_vat_invoices_enabled'),403);
  $d=$r->validate(['kind'=>'required|in:shared,vps,ai,package,credit','statement'=>'required|integer|min:1','customer'=>'required|integer|exists:customer_accounts,id','customer_name'=>'required_unless:kind,credit|nullable|string|max:200','customer_address'=>'required_unless:kind,credit|nullable|string|max:1000','refund_reference'=>'required_if:kind,credit|nullable|string|max:128','confirmed'=>'accepted']);
  $name=trim((string)config('commercial.legal_name'));$address=trim((string)config('commercial.legal_address'));$email=trim((string)config('commercial.contact_email'));
  abort_unless($name&&mb_strlen($name)<=200&&$address&&mb_strlen($address)<=1000&&filter_var($email,FILTER_VALIDATE_EMAIL)&&strlen($email)<=254,422,'Configure the legal supplier details first.');
  DB::transaction(function()use($d,$access,$name,$address,$email){
   $a=CustomerAccount::lockForUpdate()->findOrFail($d['customer']);
   if($d['kind']==='credit'){
    $id=app(\App\Commercial\SubscriptionDocuments::class)->credit($a->id,(int)$d['statement'],$d['refund_reference']);
    PlatformAudit::create(['user_id'=>Auth::guard('platform')->id(),'action'=>'commercial.credit_note_issued','subject_type'=>'CommercialInvoice','subject_id'=>$id,'details'=>['original_document_id'=>$d['statement']]]);
    app(\App\Commercial\CustomerNotices::class)->queue($a->id,'invoice-document:'.$id,'New credit note','A verified refund credit note is available in your portal.');
    return;
   }
   if($d['kind']==='package')$i=app(\App\Commercial\SubscriptionDocuments::class)->packageStatement($a->id,(int)$d['statement']);
   elseif($d['kind']==='ai'){
    $order=DB::table('billing_orders')->whereIn('organisation_id',$access->organisations($a->id))->where('id',$d['statement'])->where('purpose','gateway_credits')->where('test_mode',false)->where('status','paid')->where('currency','GBP')->lockForUpdate()->first();
    abort_unless($order&&$order->paid_at&&$order->amount_minor>0,404);
    $purchase=\Illuminate\Support\Carbon::parse($order->paid_at)->utc();
    // Original purchase invoice is immutable; refunds require separate credit notes.
    $i=(object)['id'=>$order->id,'amount_pence'=>$order->amount_minor,'period_start'=>$purchase->toDateString(),'period_end'=>$purchase->copy()->addDay()->toDateString()];
   }else{
    $i=$access->invoices($a->id,$d['kind'])->where('id',$d['statement'])->lockForUpdate()->first();
    abort_unless($i&&in_array($i->state,['open','paid'],true)&&$i->amount_pence>0,404);
    if($d['kind']==='shared')app(\App\Commercial\SubscriptionDocuments::class)->assertIndependentHosting($i);
   }
   abort_if(DB::table('commercial_invoice_documents')->where('kind',$d['kind'])->where('statement_id',$i->id)->where('document_sequence',0)->exists(),409,'Already issued. Preserve the original document.');
   $id=DB::table('commercial_invoice_documents')->insertGetId(['kind'=>$d['kind'],'statement_id'=>$i->id,'customer_account_id'=>$a->id,'supplier_name'=>$name,'supplier_address'=>$address,'supplier_email'=>$email,'customer_name'=>$d['customer_name'],'customer_address'=>$d['customer_address'],'issued_on'=>now('UTC')->toDateString(),'period_start'=>$i->period_start,'period_end'=>$i->period_end,'amount_pence'=>$i->amount_pence,'created_at'=>now()]);
   PlatformAudit::create(['user_id'=>Auth::guard('platform')->id(),'action'=>'commercial.invoice_issued','subject_type'=>'CommercialInvoice','subject_id'=>$id,'details'=>['statement_id'=>$i->id,'kind'=>$d['kind']]]);
   app(\App\Commercial\CustomerNotices::class)->queue($a->id,'invoice-document:'.$id,'New invoice','A new invoice is available in your portal.');
  });return back()->with('notice','Immutable non-VAT invoice or verified refund credit note issued.');
 }
 public function customer(){return view('customer.invoices',['documents'=>DB::table('commercial_invoice_documents')->where('customer_account_id',Auth::guard('customer')->id())->latest('id')->paginate(25)]);}
 public function pdf(int $document,StatementPdf $pdf){
  $d=DB::table('commercial_invoice_documents')->where('id',$document)->where('customer_account_id',Auth::guard('customer')->id())->first();abort_unless($d,404);
  return response($pdf->invoice($d),200,['Content-Type'=>'application/pdf','Content-Disposition'=>'attachment; filename="'.StatementPdf::invoicePrefix($d).str_pad((string)$d->id,8,'0',STR_PAD_LEFT).'.pdf"','Cache-Control'=>'private, no-store','X-Content-Type-Options'=>'nosniff']);
 }
}
