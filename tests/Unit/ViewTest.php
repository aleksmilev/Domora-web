<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Core\View;
use App\Testing\TestCase;

final class ViewTest extends TestCase
{
    public function testLayoutWrapsContent(): void
    {
        $view = new View(APP_ROOT . '/tests/fixtures/views');
        $html = $view->render('page', ['x' => '<b>'], 'layout');
        $this->assertSame('[&lt;b&gt;]', $html);
    }
}
