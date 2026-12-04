<?php
namespace App\Import;

/** Only retry errors known to be recoverable without an uncertain DB commit. */
final class MigrationRetry{
 public static function transient(\Throwable $error):bool{
  for($e=$error;$e;$e=$e->getPrevious()){
   if($e instanceof \PDOException){
    $code=(string)($e->errorInfo[0]??$e->getCode());$driver=(int)($e->errorInfo[1]??0);
    if(in_array($code,['40001','40P01','55P03'],true)||in_array($driver,[1205,1213],true))return true;
   }
   if($e instanceof \Aws\Exception\AwsException&&in_array($e->getStatusCode(),[429,500,502,503,504],true))return true;
  }
  return false;
 }
 public static function run(callable $action,callable $onRetry,int $attempts=3):mixed{
  for($n=1;;$n++){
   try{return $action();}
   catch(\Throwable $e){
    if($n>=$attempts||!self::transient($e))throw $e;
    $onRetry($n);if(!app()->environment('testing'))sleep(2**$n);
   }
  }
 }
}
