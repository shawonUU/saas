<?php
namespace App\Http\Controllers\Public\Business\Admin\Finance\Expenses;
use App\Http\Controllers\Controller;
use App\Services\Public\Business\Admin\Configurations\Branch\DocumentLocation;
use App\Models\Expanse\Expense;
use App\Services\Public\Business\Admin\Authorization\AccessControl\Access;
use App\Services\Public\Business\Admin\Shared\Lists;
use App\Services\Public\Business\Admin\Finance\Expenses\NewExpense\ExpenseService;
use Illuminate\Http\Request;
class ExpenseController extends Controller {
 public function index(Request $r,Access $a){$v=$a->check($r,'finance','expenses','expense-list');$v['records']=Lists::page(app(DocumentLocation::class)->scope(Expense::whereNull('deleted_at'),$v['business'],$v['user']),$r,['id'=>'number','approval_status'=>'text','posting_status'=>'text','description'=>'text','amount'=>'number','method'=>'text','expense_date'=>'date']);return view('public.business.admin.retail.expenses.index',$v);}
 public function store(Request $r,Access $a,ExpenseService $service){
    $v=$a->check($r,'finance','expenses','new-expense','create');
    $document=$service->submit($v['business'],$v['user'],$r->all());
    return redirect()->route('business.admin.finance.expenses.expense-list.index')->with('success',$document->posting_status==='posted'?t('Document posted.','ডকুমেন্ট পোস্ট হয়েছে।'):t('Document saved for approval. No financial posting yet.','অনুমোদনের জন্য ডকুমেন্ট সংরক্ষিত। এখনো আর্থিক পোস্টিং হয়নি।'));
 }
}
