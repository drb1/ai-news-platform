<?php
namespace Tests;
abstract class TestCase extends \Illuminate\Foundation\Testing\TestCase {
 // actingAs bypasses the real login controller; reproduce its session stamp in fixtures.
 public function actingAs(\Illuminate\Contracts\Auth\Authenticatable $user,$guard=null){
  parent::actingAs($user,$guard);
  if($guard==='platform')$this->withSession(['platform.session.user'=>(int)$user->getAuthIdentifier(),'platform.session.version'=>(int)$user->session_version]);
  if($guard==='customer')$this->withSession(['customer_id'=>(int)$user->getAuthIdentifier(),'customer_version'=>(int)$user->session_version]);
  return $this;
 }
}
