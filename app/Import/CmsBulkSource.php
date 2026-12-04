<?php
namespace App\Import;

/** Sources return bounded, ascending legacy-ID batches and normalized editorial data. */
interface CmsBulkSource{
 public function through():int;
 public function countThrough(int $through):int;
 public function batch(int $after,int $through,int $limit):array;
 public function normalize(array $page,string $language):array;
 public function identity():string;
}
