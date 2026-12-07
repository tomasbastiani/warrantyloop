<?php

namespace App\Http\Controllers\Api\Staff;

use App\Http\Controllers\Controller;
use App\Http\Resources\ClaimResource;
use App\Models\Claim;
use App\Models\ClaimAttachment;
use App\Models\ClaimMessage;
use App\Models\StaffUser;
use App\Services\ClaimWorkflow;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class ClaimController extends Controller
{
    public function __construct(private ClaimWorkflow $workflow)
    {
        ClaimResource::$forStaff = true;
    }

    public function index(Request $request)
    {
        $request->validate([
            'status' => ['nullable', 'string'],
            'service_center_id' => 'nullable|integer',
            'assigned_user_id' => 'nullable|integer',
            'in_warranty' => 'nullable|in:0,1,true,false',
            'from' => 'nullable|date',
            'to' => 'nullable|date',
            'q' => 'nullable|string|max:120',
            'per_page' => 'nullable|integer|min:1|max:'.config('warrantyloop.pagination.max'),
        ]);
        /** @var StaffUser $user */
        $user = $request->user();

        $query = Claim::with(['warranty.productModel', 'problemCategory', 'serviceCenter', 'assignedUser', 'buyer'])
            ->when($user->isTechnician(), fn ($q) => $q->where('service_center_id', $user->service_center_id ?? 0))
            ->when($request->query('status'), fn ($q, $s) => $q->whereIn('status', explode(',', $s)))
            ->when($request->query('service_center_id'), fn ($q, $v) => $q->where('service_center_id', $v))
            ->when($request->query('assigned_user_id'), fn ($q, $v) => $q->where('assigned_user_id', $v))
            ->when($request->has('in_warranty') && $request->query('in_warranty') !== '', fn ($q) => $q->where('in_warranty', $request->boolean('in_warranty')))
            ->when($request->query('from'), fn ($q, $d) => $q->whereDate('created_at', '>=', $d))
            ->when($request->query('to'), fn ($q, $d) => $q->whereDate('created_at', '<=', $d))
            ->when($request->query('q'), fn ($q, $t) => $q->where('number', 'like', '%'.mb_strtoupper(trim($t)).'%'))
            ->latest('id');

        return ClaimResource::collection($query->paginate($request->integer('per_page', config('warrantyloop.pagination.default'))));
    }

    public function show(Request $request, Claim $claim): ClaimResource
    {
        $this->authorize('view', $claim);
        $claim->load(['warranty.productModel', 'problemCategory', 'serviceCenter', 'assignedUser', 'buyer', 'attachments', 'messages', 'history']);
        $resource = new ClaimResource($claim);
        $resource->extra = [
            'allowed_transitions' => $this->workflow->allowedNext($request->user(), $claim),
            'suggested_service_center_id' => $this->workflow->suggestedServiceCenter($claim)?->id,
        ];

        return $resource;
    }

    public function status(Request $request, Claim $claim): ClaimResource
    {
        $this->authorize('view', $claim);
        $data = $request->validate([
            'status' => ['required', Rule::in(Claim::STATUSES)],
            'resolution' => ['nullable', Rule::in(Claim::RESOLUTIONS)],
            'message' => 'nullable|string|max:5000',
            'note' => 'nullable|string|max:1000',
        ]);
        $this->workflow->transition($claim, $request->user(), $data['status'], $data['resolution'] ?? null, $data['message'] ?? null, $data['note'] ?? null);

        return $this->show($request, $claim->fresh());
    }

    public function assign(Request $request, Claim $claim): ClaimResource
    {
        $this->authorize('assign', $claim);
        $data = $request->validate(['service_center_id' => 'required|integer', 'assigned_user_id' => 'nullable|integer']);
        $this->workflow->assign($claim, $request->user(), $data['service_center_id'], $data['assigned_user_id'] ?? null);

        return $this->show($request, $claim->fresh());
    }

    public function message(Request $request, Claim $claim): JsonResponse
    {
        $this->authorize('view', $claim);
        $data = $request->validate([
            'body' => 'required|string|max:5000',
            'visibility' => ['required', Rule::in([ClaimMessage::PUBLIC, ClaimMessage::INTERNAL])],
            'photo' => 'nullable|file|max:'.config('warrantyloop.photos.max_kb'),
        ]);
        $this->workflow->addMessage($claim, $request->user(), $data['body'], $data['visibility'], $request->file('photo'));

        return $this->show($request, $claim->fresh())->response()->setStatusCode(201);
    }

    public function attachment(Request $request, Claim $claim): JsonResponse
    {
        $this->authorize('view', $claim);
        $request->validate(['file' => 'required|file|max:'.config('warrantyloop.photos.max_kb')]);
        $this->workflow->addStaffAttachment($claim, $request->user(), $request->file('file'));

        return $this->show($request, $claim->fresh())->response()->setStatusCode(201);
    }

    public function file(Claim $claim, int $attachmentId)
    {
        $this->authorize('view', $claim);
        $attachment = ClaimAttachment::where('claim_id', $claim->id)->findOrFail($attachmentId);
        abort_unless(Storage::disk('private')->exists($attachment->path), 404);

        return Storage::disk('private')->response($attachment->path, 'foto', ['Cache-Control' => 'private, no-store']);
    }

    public function receipt(Claim $claim)
    {
        $this->authorize('view', $claim);
        $warranty = $claim->warranty()->first();
        abort_unless($warranty && $warranty->receipt_path && Storage::disk('private')->exists($warranty->receipt_path), 404);

        return Storage::disk('private')->response($warranty->receipt_path, 'ticket', ['Cache-Control' => 'private, no-store']);
    }
}
