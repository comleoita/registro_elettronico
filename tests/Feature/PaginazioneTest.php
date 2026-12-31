<?php

namespace Tests\Feature;

use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Pagination\Paginator;
use Tests\TestCase;

/** Anche senza indicare la vista, i pulsanti delle pagine sono quelli del registro. */
class PaginazioneTest extends TestCase
{
    public function test_vista_predefinita(): void
    {
        foreach ([new LengthAwarePaginator(range(1, 10), 50, 10), new Paginator(range(1, 11), 10)] as $p) {
            $html = (string) $p->links();
            $this->assertSame((string) $p->links('pagine'), $html);
            $this->assertStringContainsString('page=2', $html);
            $this->assertStringNotContainsString('pagination.next', $html);
        }
    }
}
