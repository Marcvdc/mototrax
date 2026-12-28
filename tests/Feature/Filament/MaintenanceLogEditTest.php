<?php

namespace Tests\Feature\Filament;

use App\Filament\Resources\MaintenanceLogResource\Pages\EditMaintenanceLog;
use App\Filament\Resources\MaintenanceLogResource\Pages\ListMaintenanceLogs;
use App\Models\MaintenanceLog;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class MaintenanceLogEditTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private MaintenanceLog $ownLog;

    private MaintenanceLog $foreignLog;

    protected function setUp(): void
    {
        parent::setUp();
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $this->user = User::factory()->create();
        $this->ownLog = MaintenanceLog::factory()->for($this->user)->create();
        $this->foreignLog = MaintenanceLog::factory()->for(User::factory())->create();
    }

    public function test_user_cannot_edit_foreign_maintenance_log(): void
    {
        $this->actingAs($this->user);

        $this->get("/admin/maintenance-logs/{$this->foreignLog->id}/edit")->assertForbidden();

        Livewire::test(ListMaintenanceLogs::class)
            ->assertActionVisible(TestAction::make('edit')->table($this->ownLog))
            ->assertActionHidden(TestAction::make('edit')->table($this->foreignLog));
    }

    public function test_owner_and_admin_can_edit_maintenance_log(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);

        foreach ([$this->user, $admin] as $editor) {
            $this->actingAs($editor);

            Livewire::test(EditMaintenanceLog::class, ['record' => $this->ownLog->getKey()])
                ->fillForm(['title' => "Bijgewerkt door {$editor->id}"])
                ->call('save')
                ->assertHasNoFormErrors();

            $this->assertSame("Bijgewerkt door {$editor->id}", $this->ownLog->refresh()->title);
        }
    }
}
