<?php

namespace App\Http\Controllers\Api\Competition;

use App\Http\Controllers\Controller;
use App\Http\Requests\Competition\UploadCompetitionDocumentRequest;
use App\Http\Resources\Competition\CompetitionDocumentResource;
use App\Models\Competition\Competition;
use App\Services\Competition\CompetitionService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Response;
use Symfony\Component\HttpFoundation\Response as ResponseStatus;

class CompetitionDocumentController extends Controller
{
    public function __construct(private readonly CompetitionService $competitionService) {}

    public function store(UploadCompetitionDocumentRequest $request, Competition $competition)
    {
        $document = $this->competitionService->uploadDocument(
            $request->user(),
            $competition,
            $request->file('document'),
        );

        return Response::successResponse(
            (new CompetitionDocumentResource($document))->resolve(),
            'Competition document uploaded successfully',
            ResponseStatus::HTTP_CREATED,
        );
    }

    public function index(Request $request, Competition $competition)
    {
        $documents = $this->competitionService->listDocuments($request->user(), $competition);

        return Response::successResponse(
            CompetitionDocumentResource::collection($documents)->resolve(),
            'Competition documents retrieved successfully',
        );
    }

    public function destroy(Request $request, Competition $competition, int $document)
    {
        $this->competitionService->deleteDocument($request->user(), $competition, $document);

        return Response::successResponse(null, 'Competition document deleted successfully');
    }
}
