<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Audit\Audit;
use App\Domain\Audit\Impersonation;
use App\Http\Controllers\Controller;
use App\Http\Resources\UserResource;
use App\Models\AuditLog;
use App\Models\Shop;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Admin › Audit log, and "View as shop". */
class AuditController extends Controller
{
    public function index(Request $request)
    {
        $logs = $this->query($request)->with('shop:id,shop_name')->paginate(min(100, (int) $request->input('per_page', 50)));

        return response()->json([
            'logs' => $logs->through(fn (AuditLog $l) => $this->row($l)),
            'actions' => Audit::ACTIONS,
            'shops' => Shop::orderBy('shop_name')->get(['id', 'shop_name'])->map(fn ($s) => ['id' => $s->id, 'name' => $s->shop_name]),
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        $query = $this->query($request)->with('shop:id,shop_name');

        return response()->streamDownload(function () use ($query) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['When', 'Who', 'Role', 'On behalf of', 'Shop', 'Action', 'Change', 'IP']);
            $query->chunk(500, function ($logs) use ($out) {
                $names = User::whereIn('id', $logs->pluck('on_behalf_of')->filter())->pluck('name', 'id');
                foreach ($logs as $l) {
                    fputcsv($out, array_map([$this, 'safe'], [
                        $l->created_at->format('Y-m-d H:i:s'), $l->actor_name, $l->actor_role, $names[$l->on_behalf_of] ?? '',
                        $l->shop?->shop_name ?? '', $l->action, $l->summary, $l->ip ?? '',
                    ]));
                }
            });
            fclose($out);
        }, 'audit-log-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv']);
    }

    public function impersonate(Request $request, Shop $shop, Impersonation $impersonation)
    {
        $data = $request->validate(['reason' => 'nullable|string|max:200']);
        $session = $impersonation->start($request->user(), $shop, $data['reason'] ?? null);

        return response()->json([
            'token' => $session['token'],
            'user' => new UserResource($session['user']->load('shop')),
            'expires_at' => $session['expires_at'],
        ]);
    }

    private function query(Request $request): Builder
    {
        $f = $request->validate([
            'shop_id' => 'nullable|integer',
            'action' => ['nullable', Rule::in(Audit::ACTIONS)],
            'actor' => 'nullable|string|max:100',
            'search' => 'nullable|string|max:100',
            'from' => 'nullable|date',
            'to' => 'nullable|date',
        ]);

        return AuditLog::query()
            ->when($f['shop_id'] ?? null, fn ($q, $v) => $q->where('shop_id', $v))
            ->when($f['action'] ?? null, fn ($q, $v) => $q->where('action', $v))
            ->when($f['actor'] ?? null, fn ($q, $v) => $q->where('actor_name', 'like', '%'.addcslashes($v, '%_').'%'))
            ->when($f['search'] ?? null, fn ($q, $v) => $q->where('summary', 'like', '%'.addcslashes($v, '%_').'%'))
            ->when($f['from'] ?? null, fn ($q, $v) => $q->where('created_at', '>=', $v))
            ->when($f['to'] ?? null, fn ($q, $v) => $q->where('created_at', '<', Carbon::parse($v)->addDay()))
            ->orderByDesc('id');
    }

    private function row(AuditLog $l): array
    {
        return [
            'id' => $l->id,
            'at' => $l->created_at,
            'actor' => ['id' => $l->actor_id, 'name' => $l->actor_name, 'role' => $l->actor_role],
            'on_behalf_of' => $l->on_behalf_of,
            'shop' => $l->shop ? ['id' => $l->shop->id, 'name' => $l->shop->shop_name] : null,
            'action' => $l->action,
            'summary' => $l->summary,
        ];
    }

    /** Stop spreadsheet apps reading a cell as a formula. */
    private function safe(?string $value): string
    {
        $value = (string) $value;

        return $value !== '' && in_array($value[0], ['=', '+', '-', '@'], true) ? "'".$value : $value;
    }
}
