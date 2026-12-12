<?php

use App\Events\Realtime\ConstrutorMessageSent;
use App\Events\Realtime\ConstrutorStudioProgress;
use App\Models\User;
use App\Services\Construtor\ConstrutorStudioService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\Event;

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    config(['ai.providers.openai.key' => null]);

    $admin = User::query()->where('email', 'admin@gestaohub.test')->first();

    if ($admin === null) {
        $admin = User::factory()->create([
            'name' => 'Admin Gestão Hub',
            'email' => 'admin@gestaohub.test',
        ]);
        $admin->assignRole('admin');
    }

    actingAsTenantUser($admin);
});

it('broadcasts studio progress and assistant message during chat', function () {
    Event::fake([ConstrutorStudioProgress::class, ConstrutorMessageSent::class]);

    fakeConstrutorAgent(construtorAgentCreateResponse(
        construtorContractsTableSchema(),
        'Montei a listagem de contratos vencendo.',
    ));

    $admin = User::query()->where('email', 'admin@gestaohub.test')->first();
    $page = app(ConstrutorStudioService::class)->createPage($admin, 'Broadcast test');

    $this->postJson(route('construtor.studio.chat', $page), [
        'message' => 'Quero uma tela de contratos vencendo',
    ])->assertOk();

    Event::assertDispatched(ConstrutorStudioProgress::class, function (ConstrutorStudioProgress $event) use ($page) {
        return $event->pageId === $page->id
            && $event->label !== '';
    });

    Event::assertDispatched(ConstrutorMessageSent::class, function (ConstrutorMessageSent $event) use ($page) {
        return $event->pageId === $page->id
            && $event->message->role === 'assistant';
    });
});
