<?php

namespace App\Http\Controllers;

use App\Ai\Support\CockpitContextResolver;
use App\Services\Cockpit\CockpitBroadcastService;
use App\Services\Cockpit\CockpitDrilldownService;
use App\Services\Cockpit\CockpitOverviewService;
use App\Services\Cockpit\CockpitTabRegistry;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;

class CockpitController extends Controller
{
    public function index(Request $request, CockpitTabRegistry $registry, CockpitBroadcastService $broadcast): Response
    {
        $tabPayload = $this->withOverview($registry->metrics('geral'), $request);

        $broadcast->dispatchTab('geral');

        $cockpitVoiceWelcome = (bool) $request->session()->pull('cockpit_voice_welcome', false);

        return Inertia::render('Cockpit/Index', [
            'tabs' => $registry->definitions(),
            'tabPayload' => $tabPayload,
            'drilldown' => null,
            'cockpitVoiceWelcome' => $cockpitVoiceWelcome,
            'cockpitVoiceAgentName' => app(CockpitContextResolver::class)->agentName(),
        ]);
    }

    public function showTab(string $tab, Request $request, CockpitTabRegistry $registry): Response
    {
        abort_unless($registry->isTabAccessible($tab), 404);

        $payload = $registry->metrics($tab);

        return Inertia::render('Cockpit/Index', [
            'tabPayload' => $tab === 'geral' ? $this->withOverview($payload, $request) : $payload,
            'drilldown' => null,
        ]);
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function withOverview(array $payload, Request $request): array
    {
        $payload['overview'] = app(CockpitOverviewService::class)->build(
            $request->string('period')->toString() ?: '30d',
        );

        return $payload;
    }

    public function drilldown(string $scope, Request $request, CockpitDrilldownService $drilldown): Response
    {
        try {
            return Inertia::render('Cockpit/Index', [
                'drilldown' => $drilldown->resolve(
                    $scope,
                    $request->string('period')->toString() ?: null,
                ),
            ]);
        } catch (InvalidArgumentException) {
            abort(404);
        }
    }
}
