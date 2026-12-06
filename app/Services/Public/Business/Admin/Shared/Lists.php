<?php

namespace App\Services\Public\Business\Admin\Shared;

use Illuminate\Http\Request;
use Illuminate\Http\Exceptions\HttpResponseException;

class Lists
{
    public static function page($query, Request $request, array $columns, array $expressions = [])
    {
        $columns=ListApprovalColumn::extend($query,$columns);
        $request->attributes->set('list_approval_filter',array_key_exists('approval_status',$columns));
        $search = trim(mb_substr((string) $request->query('q', ''), 0, 100));
        if ($search !== '') {
            $query->where(function ($q) use ($columns, $search) {
                foreach ($columns as $column => $type) {
                    if ($type === 'text' && $column !== 'approval_status') {
                        $q->orWhere($column, 'like', '%'.$search.'%');
                    }
                }
            });
        }
        $filters = $request->query('f', []);
        if (is_array($filters)) {
            foreach ($columns as $column => $type) {
                $value = $filters[$column] ?? null;
                if (! is_scalar($value) || trim((string) $value) === '') {
                    continue;
                }$value = mb_substr((string) $value, 0, 100);
                if ($column === 'approval_status') {
                    if (in_array($value,['Approved','Pending','Rejected','Cancelled'],true)) $query->where($column,$value);
                } elseif ($type === 'date' && preg_match('/^\d{4}-\d\d-\d\d$/', $value)) {
                    $query->whereDate($expressions[$column] ?? $column, $value);
                } elseif ($type === 'number' && is_numeric($value)) {
                    $query->where($column, $value);
                } elseif ($type === 'text') {
                    $query->where($column, 'like', '%'.$value.'%');
                }
            }
        }
        $sort = (string) $request->query('sort', 'id');
        $sort = array_key_exists($sort, $columns) ? $sort : 'id';
        $dir = $request->query('dir') === 'asc' ? 'asc' : 'desc';

        $query->orderBy($expressions[$sort] ?? $sort, $dir);
        if (in_array($request->query('export'), ['excel', 'pdf'], true)) {
            $response = app(ListExportService::class)->download($query, $columns, (string) ($request->route()?->getName() ?? 'records'), (string) $request->query('export'));
            throw new HttpResponseException($response);
        }
        $perPage = (int) $request->query('per_page', 15);
        if (!in_array($perPage, [10, 15, 25, 50, 100], true)) $perPage = 15;
        return $query->paginate($perPage)->withQueryString();
    }
}
