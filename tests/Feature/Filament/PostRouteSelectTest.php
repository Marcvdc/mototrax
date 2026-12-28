<?php

namespace Tests\Feature\Filament;

use App\Filament\Resources\PostResource\Pages\CreatePost;
use App\Models\Post;
use App\Models\Route;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

class PostRouteSelectTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Route $publicRoute;

    private Route $privateRoute;

    protected function setUp(): void
    {
        parent::setUp();
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $this->user = User::factory()->create();
        $this->publicRoute = Route::factory()->for(User::factory())->public()->create(['name' => 'Openbare dijkroute']);
        $this->privateRoute = Route::factory()->for(User::factory())->create(['is_public' => false, 'name' => 'Geheime bosroute']);

        $this->actingAs($this->user);
    }

    public function test_route_select_offers_only_public_routes(): void
    {
        Livewire::test(CreatePost::class)
            ->fillForm(['type' => 'route_share'])
            ->assertSee('Openbare dijkroute')
            ->assertDontSee('Geheime bosroute');
    }

    public function test_private_route_is_rejected_on_submit(): void
    {
        $this->createRouteShare($this->privateRoute)->assertHasFormErrors(['route_id']);

        $this->assertDatabaseCount(Post::class, 0);
    }

    public function test_public_route_can_be_shared(): void
    {
        $this->createRouteShare($this->publicRoute)->assertHasNoFormErrors();

        $this->assertDatabaseHas(Post::class, ['route_id' => $this->publicRoute->id]);
    }

    private function createRouteShare(Route $route): Testable
    {
        return Livewire::test(CreatePost::class)
            ->fillForm([
                'user_id' => $this->user->id,
                'type' => 'route_share',
                'content' => 'Mooie rit',
                'route_id' => $route->id,
            ])
            ->call('create');
    }
}
