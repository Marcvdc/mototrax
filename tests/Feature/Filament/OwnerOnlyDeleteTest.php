<?php

namespace Tests\Feature\Filament;

use App\Filament\Resources\MaintenanceLogResource\Pages\ListMaintenanceLogs;
use App\Filament\Resources\PostResource\Pages\ListPosts;
use App\Models\MaintenanceLog;
use App\Models\Post;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class OwnerOnlyDeleteTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $this->user = User::factory()->create();
    }

    /**
     * @return array<string, array{class-string<Model>, class-string}>
     */
    public static function resources(): array
    {
        return [
            'posts' => [Post::class, ListPosts::class],
            'onderhoudslogs' => [MaintenanceLog::class, ListMaintenanceLogs::class],
        ];
    }

    #[DataProvider('resources')]
    public function test_user_can_only_bulk_delete_own_records(string $model, string $listPage): void
    {
        [$own, $foreign] = $this->createOwnAndForeign($model);
        $this->actingAs($this->user);

        $this->bulkDelete($listPage, $own, $foreign);

        $this->assertModelMissing($own);
        $this->assertModelExists($foreign);
    }

    #[DataProvider('resources')]
    public function test_admin_can_bulk_delete_all_records(string $model, string $listPage): void
    {
        [$own, $foreign] = $this->createOwnAndForeign($model);
        $this->actingAs(User::factory()->create(['is_admin' => true]));

        $this->bulkDelete($listPage, $own, $foreign);

        $this->assertModelMissing($own);
        $this->assertModelMissing($foreign);
    }

    #[DataProvider('resources')]
    public function test_row_delete_is_only_available_for_own_records(string $model, string $listPage): void
    {
        [$own, $foreign] = $this->createOwnAndForeign($model);
        $this->actingAs($this->user);

        Livewire::test($listPage)
            ->assertActionVisible(TestAction::make('delete')->table($own))
            ->assertActionHidden(TestAction::make('delete')->table($foreign));
    }

    /**
     * @param  class-string<Model>  $model
     * @return array{Model, Model}
     */
    private function createOwnAndForeign(string $model): array
    {
        return [
            $model::factory()->for($this->user)->create(),
            $model::factory()->for(User::factory())->create(),
        ];
    }

    private function bulkDelete(string $listPage, Model ...$records): void
    {
        Livewire::test($listPage)
            ->selectTableRecords(array_map(fn (Model $record): int => $record->getKey(), $records))
            ->callAction(TestAction::make('delete')->table()->bulk());
    }
}
