<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/** Read-only audit. Run before and after enum migration; never mutate data. */
final class InspectStatusEnums extends Command
{
    protected $signature = 'statuses:inspect';
    protected $description = 'Check every database status/channel column for non-enum or unexpected values';

    public function handle(): int
    {
        if(DB::getDriverName()!=='mysql'){
            $this->error('MySQL connection required to inspect database status enums.');
            return self::FAILURE;
        }
        $file=base_path('docs/STATUS_ENUM_ALLOWED_VALUES.json');
        $rules=json_decode((string)file_get_contents($file),true,512,JSON_THROW_ON_ERROR);
        $schema=DB::getDatabaseName();$errors=0;$nonEnum=0;$checked=0;
        $columns=DB::table('information_schema.COLUMNS')->where('TABLE_SCHEMA',$schema)
            ->where(function($q){$q->where('COLUMN_NAME','status')->orWhere('COLUMN_NAME','channel')
                ->orWhere('COLUMN_NAME','order_type')->orWhere('COLUMN_NAME','delivery_method')->orWhere('COLUMN_NAME','service_type')->orWhere('COLUMN_NAME','execution_status')
                ->orWhere('COLUMN_NAME','attendance_status')->orWhere('COLUMN_NAME','previous_status')
                ->orWhere('COLUMN_NAME','subscription_status')->orWhere('COLUMN_NAME','posting_status')
                ->orWhere('COLUMN_NAME','delivery_status')->orWhere('COLUMN_NAME','kitchen_status')
                ->orWhere('COLUMN_NAME','approval_status')->orWhere('COLUMN_NAME','provider_status');})
            ->orderBy('TABLE_NAME')->orderBy('COLUMN_NAME')
            ->get(['TABLE_NAME','COLUMN_NAME','COLUMN_TYPE']);
        foreach($columns as $column){
            $table=$column->TABLE_NAME;$field=$column->COLUMN_NAME;
            $isEnum=str_starts_with(strtolower($column->COLUMN_TYPE),'enum(');
            // External provider status is raw, not application-owned. It is not a safe ENUM candidate.
            $external=$field==='provider_status';
            $allowed=$rules[$table][$field]??null;
            if(!$isEnum && !$external)$nonEnum++;
            if(!$isEnum && !$external && !$allowed){
                $this->warn("UNMAPPED {$table}.{$field} {$column->COLUMN_TYPE}");$errors++;continue;
            }
            if(!$allowed){$this->line("".($external?'EXTERNAL RAW':'ALREADY ENUM')." {$table}.{$field}");continue;}
            $checked++;
            $values=DB::table($table)->whereNotNull($field)->distinct()->pluck($field)->all();
            $unexpected=array_values(array_diff($values,$allowed));
            if($unexpected){
                $this->error("UNKNOWN {$table}.{$field} : ".json_encode(array_slice($unexpected,0,30)));
                $errors++;
            }else $this->line(($isEnum?'ENUM':'TO CONVERT')." {$table}.{$field}");
        }
        $this->info("Columns checked: {$checked}; non-enum internal status columns: {$nonEnum}; issues: {$errors}");
        return $errors===0?self::SUCCESS:self::FAILURE;
    }
}
