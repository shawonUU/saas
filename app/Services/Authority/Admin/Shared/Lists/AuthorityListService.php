<?php
namespace App\Services\Authority\Admin\Shared\Lists;

use App\Services\Public\Business\Admin\Shared\ListExportService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

class AuthorityListService
{
    // Explicit, controller-supplied allowlists: never use a request value as a SQL column.
    public function filter(Builder $query, Request $request, array $rules): void
    {
        if (!isset($rules['approval_status']) && !isset($rules['approval']) && \App\Services\Public\Business\Admin\Shared\ListApprovalColumn::available($query)) $rules['approval_status']=['exact','approval_status'];
        $request->attributes->set('authority_list_approval_filter',isset($rules['approval_status']));
        $values = $request->query('f', []);
        if (!is_array($values)) return;
        foreach ($rules as $key => $rule) {
            $raw = $values[$key] ?? null;
            if (!is_scalar($raw)) continue;
            $value = mb_substr(trim((string) $raw), 0, 100);
            if ($value === '') continue;
            $kind = $rule[0];
            $field = $rule[1] ?? null;
            switch ($kind) {
                case 'text':
                    $query->where($field, 'like', '%'.$value.'%');
                    break;
                case 'textAny':
                    $query->where(function (Builder $q) use ($field, $value) {
                        foreach ($field as $column) $q->orWhere($column, 'like', '%'.$value.'%');
                    });
                    break;
                case 'number':
                    $query->where($field, ctype_digit($value) ? (int) $value : -1);
                    break;
                case 'amount':
                    $query->where($field, is_numeric($value) ? (float) $value : -1);
                    break;
                case 'bool':
                    if (in_array(strtolower($value), ['1', 'yes', 'active', 'enabled'], true)) $query->where($field, true);
                    elseif (in_array(strtolower($value), ['0', 'no', 'inactive', 'disabled'], true)) $query->where($field, false);
                    else $query->whereRaw('1=0');
                    break;
                case 'exact':
                    $query->where($field, $value);
                    break;
                case 'relation':
                    $query->whereHas($field, fn (Builder $q) => $q->where($rule[2], 'like', '%'.$value.'%'));
                    break;
                case 'relations':
                    $query->where(function (Builder $q) use ($field, $value) {
                        foreach ($field as [$relation,$column]) $q->orWhereHas($relation, fn (Builder $sub) => $sub->where($column,'like','%'.$value.'%'));
                    });
                    break;
                case 'count':
                    $query->has($field, '=', ctype_digit($value) ? (int) $value : -1);
                    break;
                case 'dates':
                    // Accept a local YYYY-MM-DD date; display formatting is independent.
                    $dt = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);
                    if (!$dt || $dt->format('Y-m-d') !== $value) { $query->whereRaw('1=0'); break; }
                    $query->where(function (Builder $q) use ($field, $value) {
                        foreach ($field as $column) $q->orWhereDate($column, $value);
                    });
                    break;
            }
        }
    }
    public function perPage(Request $request, int $default = 15): int
    {
        $requested = (int) $request->query('per_page', $default);
        return in_array($requested, [10,15,25,50,100], true) ? $requested : $default;
    }
    public function export(Builder $query, Request $request, array $columns, string $title): mixed
    {
        $format = (string) $request->query('export','');
        if (!in_array($format, ['excel','pdf'], true)) return null;
        if (!isset($columns['approval_status']) && \App\Services\Public\Business\Admin\Shared\ListApprovalColumn::available($query)) $columns['approval_status']=['label'=>'Approval Status','label_bn'=>'অনুমোদনের অবস্থা'];
        return app(ListExportService::class)->download($query, $columns, $title, $format);
    }
}
