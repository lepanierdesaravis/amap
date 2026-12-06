<?php

namespace App\Http\Controllers;

use App\Filament\Pages\Dashboard;
use App\Models\ContractOffer;
use App\Models\Distribution;
use App\Models\Producer;
use App\Services\DistributionDocuments;
use App\Services\SubscriberList;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/**
 * Téléchargements de l'espace producteur (récapitulatifs, adhérents engagés). Le reste de l'espace
 * est dans la gestion. Les modifications de la fiche passent par le référent (décision du 15/11/2026).
 */
class ProducerSpaceController extends Controller
{
    /** L'espace producteur est dans la gestion : tableau de bord et pointage, communs avec le référent. */
    public function index(): RedirectResponse
    {
        return redirect()->to(Dashboard::getUrl(panel: 'gestion'));
    }

    /** Liste des souscripteurs, si le référent l'a rendue visible. */
    public function subscribers(Request $request, ContractOffer $offer, string $format, SubscriberList $list): HttpResponse
    {
        abort_unless($offer->producer_id === $this->producer($request)->id && $offer->share_members_with_producer, 403);

        return $format === 'csv' ? $list->csv($offer) : $list->pdf($offer);
    }

    public function summary(Request $request, Distribution $distribution, DistributionDocuments $documents): Response
    {
        $producer = $this->producer($request);

        return $documents->summaryPdf($distribution, $producer)->download($documents->filename('recapitulatif', $distribution, $producer));
    }

    private function producer(Request $request): Producer
    {
        return $request->user()->producer ?? abort(404, 'Aucune fiche producteur n\'est rattachée à ce compte.');
    }
}
