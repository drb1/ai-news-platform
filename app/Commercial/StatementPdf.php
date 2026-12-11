<?php
namespace App\Commercial;
use Illuminate\Support\Str;
/** Small text-only PDF writer, no external renderer or network fetches. */
final class StatementPdf{
 public function render(object $invoice,string $kind,string $customer):string{
  $lines=[
   'HOSTING BILLING STATEMENT',
   'Reference: '.$kind.'-'.$invoice->id,
   'Supplier: '.(config('commercial.legal_name')?:config('lnn.platform_name')),
   'Supplier address: '.(config('commercial.legal_address')?:'Not configured'),
   'Contact: '.(config('commercial.contact_email')?:'Contact your operator'),
   'Customer: '.$customer,
   'Period: '.$invoice->period_start.' to '.$invoice->period_end.' (exclusive)',
   'Amount: GBP '.number_format($invoice->amount_pence/100,2),
   'Status: '.strtoupper($invoice->state),
   'Recorded paid: '.($invoice->paid_at??'Not recorded'),
   '',
   'Hosting statement for your records. Not a VAT invoice.',
   'Payment status reflects the platform ledger; verify disputed payments with support.'
  ];
  return $this->document($lines);
 }
 public static function invoicePrefix(object $d):string{return (int)($d->document_sequence??0)>0?'CN-':match($d->kind){'ai'=>'AI-','package'=>'SUB-',default=>'HOST-'};}
 public function invoice(object $d):string{
  if((int)($d->document_sequence??0)>0)return $this->document(['CREDIT NOTE','Credit note number: '.self::invoicePrefix($d).str_pad((string)$d->id,8,'0',STR_PAD_LEFT),'Issued: '.$d->issued_on,'Supplier: '.$d->supplier_name,'Supplier address: '.$d->supplier_address,'Contact: '.$d->supplier_email,'Bill to: '.$d->customer_name,'Billing address: '.$d->customer_address,'Original invoice: '.$d->original_invoice_number,'Original billing order: '.$d->statement_id,'Refund reference: '.$d->refund_reference,'Credit amount: GBP '.number_format($d->amount_pence/100,2),'Verified completed refund. No VAT charged.']);
  return $this->document(['INVOICE','Invoice number: '.self::invoicePrefix($d).str_pad((string)$d->id,8,'0',STR_PAD_LEFT),'Issued: '.$d->issued_on,'Supplier: '.$d->supplier_name,'Supplier address: '.$d->supplier_address,'Contact: '.$d->supplier_email,'Bill to: '.$d->customer_name,'Billing address: '.$d->customer_address,'Service: '.(match($d->kind){'shared'=>'Publisher hosting','vps'=>'Dedicated VPS hosting','ai'=>'Prepaid AI usage credits','package'=>'Publishing subscription (software and applicable hosting)',default=>'Service'}),($d->kind==='ai'?'Purchase date: '.$d->period_start:'Service period: '.$d->period_start.' to '.$d->period_end.' (exclusive)'),'Statement reference: '.$d->kind.'-'.$d->statement_id,(in_array($d->kind,['ai','package'],true)?'Original paid amount: GBP ':'Total due: GBP ').number_format($d->amount_pence/100,2),'No VAT charged. This is not a VAT invoice.',($d->kind==='ai'?'Original paid purchase; subsequent refunds and disputes are accounted for separately.':'Payment status and payment instructions are available in your customer portal.')]);
 }
 private function document(array $lines):string{
  $rows=[];foreach($lines as $line){$line=preg_replace('/[^\x20-\x7e]/',' ',Str::ascii($line));foreach(explode("\n",wordwrap(substr($line,0,1000),86,"\n",true)) as $row)$rows[]=$row;}
  $pages=array_chunk($rows,35);$objects=[1=>'<< /Type /Catalog /Pages 2 0 R >>',3=>'<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>'];$kids=[];
  foreach($pages as $i=>$page){$pageId=4+2*$i;$streamId=$pageId+1;$kids[]=$pageId.' 0 R';$stream="BT /F1 11 Tf 48 785 Td 18 TL\n";
   foreach($page as $line){$safe=str_replace(['\\','(',')'],['\\\\','\\(','\\)'],$line);$stream.="(".$safe.") Tj T*\n";}$stream.="ET\n";
   $objects[$pageId]='<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Resources << /Font << /F1 3 0 R >> >> /Contents '.$streamId.' 0 R >>';
   $objects[$streamId]='<< /Length '.strlen($stream)." >>\nstream\n".$stream.'endstream';
  }
  $objects[2]='<< /Type /Pages /Kids ['.implode(' ',$kids).'] /Count '.count($pages).' >>';ksort($objects);
  $pdf="%PDF-1.4\n";$offsets=[0];foreach($objects as $id=>$object){$offsets[$id]=strlen($pdf);$pdf.=$id." 0 obj\n".$object."\nendobj\n";}
  $xref=strlen($pdf);$pdf.="xref\n0 ".count($offsets)."\n0000000000 65535 f \n";foreach(array_slice($offsets,1) as $offset)$pdf.=sprintf("%010d 00000 n \n",$offset);
  return $pdf."trailer\n<< /Size ".count($offsets)." /Root 1 0 R >>\nstartxref\n".$xref."\n%%EOF\n";
 }
}
