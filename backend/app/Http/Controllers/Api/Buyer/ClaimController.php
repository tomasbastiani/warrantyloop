<?php

namespace App\Http\Controllers\Api\Buyer;

use App\Http\Controllers\Controller;
use App\Http\Requests\Buyer\CreateClaimRequest;
use App\Http\Resources\ClaimResource;
use App\Models\Claim;
use App\Models\ClaimAttachment;
use App\Models\ProblemCategory;
use App\Services\ClaimWorkflow;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class ClaimController extends Controller
{
    public function __construct(private ClaimWorkflow $workflow)
    {
        ClaimResource::$forStaff = false;
    }

    public function categories(): JsonResponse
    {
        return response()->json(ProblemCategory::where('is_active', true)->orderBy('sort_order')->get(['id', 'label']));
    }

    public function index(Request $request)
    {
        $claims = Claim::where('buyer_id', $request->user()->id)
            ->with(['warranty.productModel', 'problemCategory', 'serviceCenter'])
            ->latest('id')->get();

        return ClaimResource::collection($claims);
    }

    public function store(CreateClaimRequest $request): JsonResponse
    {
        $claim = $this->workflow->create($request->user(), $request->validated(), $request->file('photos', []));

        return $this->show($request, $claim->id)->response()->setStatusCode(201);
    }

    public function show(Request $request, int $id): ClaimResource
    {
        $claim = $this->own($request, $id);

        return new ClaimResource($claim->load(['warranty.productModel', 'problemCategory', 'serviceCenter', 'attachments', 'messages', 'history']));
    }

    public function message(Request $request, int $id): JsonResponse
    {
        $request->validate(['body' => 'required|string|min:1|max:5000', 'photo' => 'nullable|file|max:'.config('warrantyloop.photos.max_kb')]);
        $claim = $this->own($request, $id);
        $this->workflow->addMessage($claim, $request->user(), $request->input('body'), 'public', $request->file('photo'));

        return $this->show($request, $id)->response()->setStatusCode(201);
    }

    public function attachment(Request $request, int $id, int $attachmentId)
    {
        $claim = $this->own($request, $id)->load('messages');
        $attachment = ClaimAttachment::where('claim_id', $claim->id)->findOrFail($attachmentId);
        if ($attachment->claim_message_id) {
            $msg = $claim->messages->firstWhere('id', $attachment->claim_message_id);
            abort_unless($msg && $msg->visibility === 'public', 404);
        }
        abort_unless(Storage::disk('private')->exists($attachment->path), 404);

        return Storage::disk('private')->response($attachment->path, 'foto', ['Cache-Control' => 'private, no-store']);
    }

    private function own(Request $request, int $id): Claim
    {
        $claim = Claim::findOrFail($id);
        $this->authorizeForUser($request->user(), 'view', $claim);

        return $claim;
    }
}
