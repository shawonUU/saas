<?php
namespace App\Services\Public\Business\Admin\Shared;

use Illuminate\Database\Eloquent\Builder;

final class ListApprovalColumn
{
    public static function available($query): bool
    {
        if (!$query instanceof Builder) return false;
        $model=$query->getModel(); $base=$query->getQuery(); $table=$model->getTable();
        // A projected or joined report may not represent a single underlying record.
        if ($base->from!==$table || $base->joins || $base->groups || $base->unions || $base->aggregate || $base->distinct) return false;
        if ($base->columns!==null && !in_array('*',$base->columns,true) && !in_array($table.'.*',$base->columns,true) && !in_array('approval_status',$base->columns,true) && !in_array($table.'.approval_status',$base->columns,true)) return false;
        return $model->getConnection()->getSchemaBuilder()->hasColumn($table,'approval_status');
    }

    public static function extend($query, array $columns): array
    {
        if (!array_key_exists('approval_status',$columns) && self::available($query)) $columns['approval_status']='text';
        return $columns;
    }
}
