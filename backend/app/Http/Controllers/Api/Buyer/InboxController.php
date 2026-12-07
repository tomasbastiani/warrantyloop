<?php

namespace App\Http\Controllers\Api\Buyer;

use App\Http\Controllers\Controller;
use App\Models\BuyerInboxMessage;
use App\Models\Recall;
use App\Models\RecallNotice;
use App\Services\RecallService;
use Illuminate\Http\Request;

class InboxController extends Controller
{
    public function __construct(private RecallService $recalls)
    {
    }

    public function index(Request $request)
    {
        $buyer = $request->user();
        $page = BuyerInboxMessage::where('buyer_id', $buyer->id)->orderByDesc('id')
            ->paginate(min($request->integer('per_page', 20), config('warrantyloop.pagination.max')));

        return [
            'data' => collect($page->items())->map(fn (BuyerInboxMessage $m) => [
                'id' => $m->id, 'type' => $m->type, 'title' => $m->title, 'body' => $m->body, 'link' => $m->link,
                'read_at' => $m->read_at?->toIso8601String(), 'created_at' => $m->created_at?->toIso8601String(),
            ]),
            'unread' => BuyerInboxMessage::where('buyer_id', $buyer->id)->whereNull('read_at')->count(),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total()],
        ];
    }

    public function read(Request $request, int $id)
    {
        $message = BuyerInboxMessage::where('buyer_id', $request->user()->id)->findOrFail($id);
        $message->update(['read_at' => $message->read_at ?? now()]);

        return response()->noContent();
    }

    public function readAll(Request $request)
    {
        BuyerInboxMessage::where('buyer_id', $request->user()->id)->whereNull('read_at')->update(['read_at' => now()]);

        return response()->noContent();
    }

    /** Safety recall notices not confirmed yet (for the highlighted banner). */
    public function pendingSafety(Request $request)
    {
        $notices = RecallNotice::where('buyer_id', $request->user()->id)
            ->whereNull('acknowledged_at')->whereNull('resolved_at')
            ->whereHas('recall', fn ($q) => $q->where('severity', 'safety')->where('status', 'published'))
            ->with('recall')->orderBy('id')->get();

        return ['data' => $notices->map(fn (RecallNotice $n) => [
            'id' => $n->id, 'warranty_id' => $n->warranty_id,
            'recall' => ['id' => $n->recall->id, 'title' => $n->recall->title, 'severity' => $n->recall->severity, 'instructions' => $n->recall->instructions],
        ])];
    }

    public function acknowledge(Request $request, int $id)
    {
        $notice = $this->recalls->acknowledge($request->user(), $id);

        return ['data' => ['id' => $notice->id, 'acknowledged_at' => $notice->acknowledged_at?->toIso8601String()]];
    }
}
