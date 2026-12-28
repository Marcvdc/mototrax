<?php

namespace Tests\Feature\Filament;

use App\Filament\Resources\RouteResource\Pages\ListRoutes;
use App\Models\Route;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class RouteBulkDeleteTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Route $ownRoute;

    private Route $foreignRoute;

    protected function setUp(): void
    {
        parent::setUp();
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $this->user = User::factory()->create();
        $this->ownRoute = Route::factory()->for($this->user)->create();
        $this->foreignRoute = Route::factory()->for(User::factory())->public()->create();
    }

    public function test_user_can_only_bulk_delete_own_routes(): void
    {
        $this->actingAs($this->user);

        $this->bulkDeleteBothRoutes();

        $this->assertModelMissing($this->ownRoute);
        $this->assertModelExists($this->foreignRoute);
    }

    public function test_admin_can_bulk_delete_all_routes(): void
    {
        $this->actingAs(User::factory()->create(['is_admin' => true]));

        $this->bulkDeleteBothRoutes();

        $this->assertModelMissing($this->ownRoute);
        $this->assertModelMissing($this->foreignRoute);
    }

    private function bulkDeleteBothRoutes(): void
    {
        Livewire::test(ListRoutes::class)
            ->selectTableRecords([$this->ownRoute->getKey(), $this->foreignRoute->getKey()])
            ->callAction(TestAction::make('delete')->table()->bulk());
    }
}
