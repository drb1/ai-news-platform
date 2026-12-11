<?php
namespace App\Editorial;
final class HistoricalBatchErrors{
 public const RETRYABLE='batch_model_rejected_unprocessed';
 public static function code(array $record):string{
  $body=$record['response']['body']??null;
  $error=$record['error']??(is_array($body)?($body['error']??null):null);
  $code=is_array($error)?($error['code']??null):null;
  // Only explicit model rejection with no recorded token usage is automatically recoverable.
  if($code==='model_not_found'&&empty($body['usage'])&&($record['response']['status_code']??null)!==200)return self::RETRYABLE;
  if(is_string($code)&&preg_match('/^[a-z0-9_]{1,55}$/D',$code))return 'batch_provider_'.$code;
  if(!$record)return 'batch_result_missing';
  return 'batch_provider_error';
 }
 public static function allRejected(array $batch):bool{
  $errors=$batch['errors']['data']??[];
  $counts=$batch['request_counts']??[];
  return ($batch['status']??null)==='failed'&&($counts['total']??null)===0&&($counts['completed']??null)===0&&($counts['failed']??null)===0&&empty($batch['output_file_id'])&&empty($batch['error_file_id'])&&is_array($errors)&&count($errors)>0&&collect($errors)->every(fn($e)=>($e['code']??null)==='model_not_found'&&($e['param']??null)==='body.model');
 }
 public static function validation(\Throwable $e):string{
  return match($e->getMessage()){
   'invalid_summary_output'=>'batch_invalid_summary',
   'invalid_translation_output'=>'batch_invalid_translation',
   'provider_response_incomplete'=>'batch_response_incomplete',
   'translation_layout_mismatch'=>'batch_layout_mismatch',
   default=>'batch_invalid_translation_result'
  };
 }
 public static function shouldPause(int $failed,int $total,bool $modelRejected):bool{
  return $modelRejected||($total>0&&$failed*100>=$total*20);
 }
}
