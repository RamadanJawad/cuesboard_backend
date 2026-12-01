<?php

namespace App\Http\Controllers\Api\Competition;

use App\Http\Controllers\Controller;
use App\Http\Requests\Competition\StoreCompetitionRequest;
use App\Http\Requests\Competition\ListCompetitionsRequest;
use App\Http\Requests\Competition\ListOrganizerCompetitionsRequest;
use App\Http\Requests\Competition\UpdateCompetitionRequest;
use App\Http\Resources\Competition\CompetitionDetailResource;
use App\Http\Resources\Competition\CompetitionMutationResource;
use App\Http\Resources\Competition\CompetitionListResource;
use App\Http\Resources\Competition\OrganizerCompetitionDetailResource;
use App\Http\Resources\Competition\OrganizerCompetitionListResource;
use App\Http\Resources\PaginationResource;
use App\Models\Competition\Competition;
use App\Services\Competition\CompetitionService;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Response;
use Symfony\Component\HttpFoundation\Response as ResponseStatus;

class CompetitionController extends Controller
{
    public function __construct(private readonly CompetitionService $competitionService)
    {
    }

    public function store(StoreCompetitionRequest $request)
    {
        $data = $request->validated();
        $hasPlayerNames = !empty($data['player_names'] ?? []);
        $key = $this->idempotencyKey($request, $hasPlayerNames);
        if ($key !== null) {
            $data['_idempotency_key'] = $key;
            $data['_idempotency_payload_hash'] = $this->payloadHash($data);
        }
        $competition = $this->competitionService->create($request->user(), $data);

        return Response::successResponse(
            (new CompetitionMutationResource($competition))->resolve(),
            'Competition created successfully',
            ResponseStatus::HTTP_CREATED,
        );
    }

    public function index(ListCompetitionsRequest $request)
    {
        $competitions = $this->competitionService->listForPlayers($request->validated());
        $pagination   = (new PaginationResource($competitions, CompetitionListResource::class))->resolve($request);

        return Response::successResponse($pagination, 'Competitions retrieved successfully');
    }

    public function organizerIndex(ListOrganizerCompetitionsRequest $request)
    {
        $competitions = $this->competitionService->listForOrganizer(
            $request->user(),
            $request->validated(),
        );
        $pagination   = (new PaginationResource($competitions, OrganizerCompetitionListResource::class))->resolve($request);

        return Response::successResponse($pagination, 'Organizer competitions retrieved successfully');
    }

    public function show(Request $request, Competition $competition)
    {
        $viewer = Auth::guard('sanctum')->user() ?? $request->user();
        $competition = $this->competitionService->show($viewer, $competition);

        $response = Response::successResponse(
            (new CompetitionDetailResource($competition))->resolve(),
            'Competition retrieved successfully',
        );
        $response->headers->set('Cache-Control', 'private, no-store');
        $response->headers->set('Vary', 'Authorization');

        return $response;
    }

    public function showForOrganizer(Request $request, Competition $competition)
    {
        $competition = $this->competitionService->showForOrganizer($request->user(), $competition);

        return Response::successResponse(
            (new OrganizerCompetitionDetailResource($competition))->resolve(),
            'Organizer competition retrieved successfully',
        );
    }

    public function update(UpdateCompetitionRequest $request, Competition $competition)
    {
        $data = $request->validated();
        $hasPlayerNames = !empty($data['player_names_to_add'] ?? []);
        $key = $this->idempotencyKey($request, $hasPlayerNames);
        if ($key !== null) {
            $data['_idempotency_key'] = $key;
            $data['_idempotency_payload_hash'] = $this->payloadHash($data);
        }
        $competition = $this->competitionService->update(
            $request->user(),
            $competition,
            $data,
        );

        return Response::successResponse(
            (new CompetitionMutationResource($competition))->resolve(),
            'Competition updated successfully',
        );
    }

    private function idempotencyKey(Request $request, bool $required): ?string
    {
        if (!$request->hasHeader('Idempotency-Key')) {
            if ($required) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'Idempotency-Key' => 'This header is required when adding placeholder players.',
                ]);
            }
            return null;
        }

        $key = $request->header('Idempotency-Key');
        if (!is_string($key) || trim($key) === '' || strlen($key) > 128) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'Idempotency-Key' => 'Provide a non-empty key of at most 128 characters.',
            ]);
        }

        return $key;
    }

    private function payloadHash(array $payload): string
    {
        $canonicalize = function (mixed $value) use (&$canonicalize): mixed {
            if ($value instanceof UploadedFile) {
                return [
                    '__file' => hash_file('sha256', $value->getRealPath()),
                    'name' => $value->getClientOriginalName(),
                    'mime' => $value->getMimeType(),
                    'size' => $value->getSize(),
                ];
            }
            if (!is_array($value)) {
                return $value;
            }
            if (!array_is_list($value)) {
                ksort($value);
            }
            foreach ($value as $key => $item) {
                $value[$key] = $canonicalize($item);
            }
            return $value;
        };

        return hash('sha256', json_encode($canonicalize($payload), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
    }

    public function destroy(Request $request, Competition $competition)
    {
        $this->competitionService->delete($request->user(), $competition);

        return Response::successResponse(null, 'Competition deleted successfully');
    }
}
