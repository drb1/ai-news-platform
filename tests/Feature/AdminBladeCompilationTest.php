<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Blade;
use Tests\TestCase;

final class AdminBladeCompilationTest extends TestCase
{
    public function test_newsroom_layout_and_editor_compile_to_valid_php(): void
    {
        foreach (['admin/layout.blade.php', 'admin/edit.blade.php', 'admin/billing.blade.php', 'customer/orders.blade.php', 'customer/autopay.blade.php'] as $view) {
            $compiled = Blade::compileString(file_get_contents(resource_path('views/'.$view)));
            $tokens = token_get_all($compiled, TOKEN_PARSE);
            $this->assertNotEmpty($tokens, $view);
        }
    }
}
