<?php

namespace Tests\Feature\Filament;

use App\Filament\Resources\PostResource\Pages\CreatePost;
use App\Filament\Resources\PostResource\Pages\ListPosts;
use App\Models\MaintenanceLog;
use App\Models\Post;
use App\Models\Route;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

class PostPrivacyTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private User $admin;

    private MaintenanceLog $ownLog;

    private MaintenanceLog $foreignLog;

    protected function setUp(): void
    {
        parent::setUp();
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $this->user = User::factory()->create();
        $this->admin = User::factory()->create(['is_admin' => true]);
        $this->ownLog = MaintenanceLog::factory()->for($this->user)->create(['title' => 'Eigen beurt']);
        $this->foreignLog = MaintenanceLog::factory()->for(User::factory())->create(['title' => 'Andermans beurt']);
    }

    public function test_user_is_offered_only_own_maintenance_logs(): void
    {
        $this->actingAs($this->user);

        Livewire::test(CreatePost::class)
            ->fillForm(['type' => 'maintenance'])
            ->assertSee('Eigen beurt')
            ->assertDontSee('Andermans beurt');
    }

    public function test_admin_is_offered_all_maintenance_logs(): void
    {
        $this->actingAs($this->admin);

        Livewire::test(CreatePost::class)
            ->fillForm(['type' => 'maintenance'])
            ->assertSee('Eigen beurt')
            ->assertSee('Andermans beurt');
    }

    public function test_foreign_maintenance_log_is_rejected_on_submit(): void
    {
        $this->actingAs($this->user);

        $this->createMaintenancePost($this->foreignLog)->assertHasFormErrors(['maintenance_log_id']);
        $this->assertDatabaseCount(Post::class, 0);

        $this->createMaintenancePost($this->ownLog)->assertHasNoFormErrors();
        $this->assertDatabaseHas(Post::class, ['maintenance_log_id' => $this->ownLog->id]);
    }

    public function test_post_list_hides_name_of_foreign_private_route(): void
    {
        $owner = User::factory()->create();
        $private = Route::factory()->for($owner)->create(['is_public' => false, 'name' => 'Geheime bosroute']);
        $public = Route::factory()->for($owner)->public()->create(['name' => 'Openbare dijkroute']);
        Post::factory()->routeShare($private)->create();
        Post::factory()->routeShare($public)->create();
        Post::factory()->text()->create();

        $this->actingAs($this->user);
        Livewire::test(ListPosts::class)->assertSee('Openbare dijkroute')->assertDontSee('Geheime bosroute');

        foreach ([$owner, $this->admin] as $allowedViewer) {
            $this->actingAs($allowedViewer);
            Livewire::test(ListPosts::class)->assertSee('Openbare dijkroute')->assertSee('Geheime bosroute');
        }
    }

    private function createMaintenancePost(MaintenanceLog $log): Testable
    {
        return Livewire::test(CreatePost::class)
            ->fillForm([
                'user_id' => $this->user->id,
                'type' => 'maintenance',
                'content' => 'Weer rijklaar',
                'maintenance_log_id' => $log->id,
            ])
            ->call('create');
    }
}
