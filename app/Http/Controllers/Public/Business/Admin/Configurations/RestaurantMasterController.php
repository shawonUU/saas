<?php

namespace App\Http\Controllers\Public\Business\Admin\Configurations;

use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Models\BusinessUser;
use App\Services\Public\Business\Admin\Settings\NavigationManagement\BusinessNavigation;
use App\Services\Public\Business\Admin\Configurations\Approval\MasterDataApprovalService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

abstract class RestaurantMasterController extends Controller
{
    protected const SLUG = '';

    protected const TITLE = '';

    protected const TITLE_BN = '';

    protected const MODEL = '';

    protected const FIELDS = [];

    protected function fields(Business $tenant): array
    {
        return static::FIELDS;
    }

    private function context(Request $request): array
    {
        $tenant = $request->attributes->get('current_business');
        abort_unless($tenant instanceof Business, 404);
        $logged = Auth::guard('business_admin')->user();
        abort_unless($logged && (int) $logged->business_id === (int) $tenant->id, 403);
        $user = BusinessUser::with('role')->where('business_id', $tenant->id)->findOrFail($logged->id);
        $modules = app(BusinessNavigation::class)->forBusiness($tenant, $user);
        $module = $modules->firstWhere('slug', 'configurations');
        $menu = $module?->menus->firstWhere('slug', static::SLUG);
        abort_unless($menu && $menu->children->isEmpty(), 403);

        $owner = $user->isOwnerOf($tenant);
        $permissions = ['create' => $owner, 'update' => $owner, 'delete' => $owner];
        if (! $owner) {
            $accesses = $user->accesses()->where('module_id', $module->id)
                ->where('menu_id', $menu->id)->whereNull('child_menu_id')
                ->where('is_active', true)->where('approval_status', 'Approved')->get();
            foreach (array_keys($permissions) as $action) {
                $permissions[$action] = $accesses->contains(fn ($access) => $access->can_view && $access->{'can_'.$action});
            }
        }

        return [$tenant, $user, $modules, $permissions];
    }

    public function index(Request $request, string $business)
    {
        [$tenant, $user, $modules, $permissions] = $this->context($request);
        $fields = $this->fields($tenant);
        $columns = ['id' => ['label' => 'ID', 'label_bn' => 'আইডি', 'type' => 'integer'],
            'code' => ['label' => 'Code', 'label_bn' => 'কোড', 'type' => 'text']]
            + $fields + ['approval_status'=>['label'=>'Approval Status','label_bn'=>'অনুমোদনের অবস্থা','type'=>'text'], 'is_active' => ['label' => 'Status', 'label_bn' => 'অবস্থা', 'type' => 'status'],
                'created_at' => ['label' => 'Created', 'label_bn' => 'তৈরির তারিখ', 'type' => 'date'],
                'updated_at' => ['label' => 'Updated', 'label_bn' => 'সংশোধনের তারিখ', 'type' => 'date']];
        $query = (static::MODEL)::query()->where('business_id', $tenant->id);
        if(in_array(static::SLUG,['dining-areas','tables'],true))app(\App\Services\Public\Business\Admin\Configurations\Branch\RestaurantBranch::class)->scope($query,$tenant,$user);
        $search = mb_substr(trim((string) $request->query('search', '')), 0, 100);
        if ($search !== '') {
            $searchable = array_keys(array_filter($fields, fn ($field) => in_array(
                $field['type'], ['text', 'phone', 'email', 'textarea', 'currency', 'hex'], true)));
            $query->where(function ($q) use ($search, $searchable) {
                $q->where('code', 'like', '%'.$search.'%');
                foreach ($searchable as $column) {
                    $q->orWhere($column, 'like', '%'.$search.'%');
                }
            });
        }
        $filters = $request->query('f', []);
        if (! is_array($filters)) {
            $filters = [];
        }
        $filters = array_intersect_key($filters, $columns);
        foreach ($filters as $column => $value) {
            if (! is_scalar($value)) {
                continue;
            }
            $value = trim(mb_substr((string) $value, 0, 120));
            if ($value === '') {
                continue;
            }
            $type = $columns[$column]['type'];
            if (in_array($type, ['status', 'boolean'], true)) {
                if (in_array($value, ['0', '1'], true)) {
                    $query->where($column, (int) $value);
                }
            } elseif (in_array($type, ['integer', 'category'], true)) {
                if (ctype_digit($value)) {
                    $query->where($column, (int) $value);
                }
            } elseif ($type === 'decimal') {
                if (is_numeric($value)) {
                    $query->where($column, (float) $value);
                }
            } elseif ($type === 'date') {
                if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
                    $query->whereDate($column, $value);
                }
            } elseif ($type === 'select') {
                if (isset($columns[$column]['options'][$value])) {
                    $query->where($column, $value);
                }
            } else {
                $query->where($column, 'like', '%'.$value.'%');
            }
        }
        $sort = (string) $request->query('sort', 'id');
        if (! isset($columns[$sort])) {
            $sort = 'id';
        }
        $dir = strtolower((string) $request->query('dir', 'desc')) === 'asc' ? 'asc' : 'desc';
        $perPage = (int) $request->query('per_page', 15);
        if (! in_array($perPage, [10, 15, 25, 50, 100], true)) {
            $perPage = 15;
        }
        $query->orderBy($sort, $dir);
        if (in_array($request->query('export'), ['excel','pdf'], true)) {
            return app(\App\Services\Public\Business\Admin\Shared\ListExportService::class)->download($query, $columns, static::TITLE, (string)$request->query('export'));
        }
        $records = $query->paginate($perPage)->withQueryString();

        return view('public.business.admin.configurations.'.static::SLUG.'.index', [
            'business' => $tenant, 'user' => $user, 'modules' => $modules,
            'title' => static::TITLE, 'titleBn' => static::TITLE_BN,
            'fields' => $fields, 'columns' => $columns, 'records' => $records,
            'filters' => $filters, 'search' => $search, 'sort' => $sort, 'dir' => $dir,
            'perPage' => $perPage, 'permissions' => $permissions,
            'categories' => collect(),
            'routePrefix' => 'business.admin.configurations.'.static::SLUG,
            'pendingChanges'=>app(MasterDataApprovalService::class)->pendingChanges($tenant,static::SLUG,$records->pluck('id')->all()),
        ]);
    }

    public function store(Request $request, string $business, MasterDataApprovalService $service)
    {
        [$tenant,$user,,$permissions]=$this->context($request);
        abort_unless($permissions['create'],403);
        $doc=$service->submit($tenant,$user,static::SLUG,'create',$request->all());
        return redirect()->route('business.admin.configurations.'.static::SLUG.'.index',['business'=>$business])->with('success',$service->message($doc));
    }

    public function update(Request $request, string $business, int $record, MasterDataApprovalService $service)
    {
        [$tenant,$user,,$permissions]=$this->context($request);
        abort_unless($permissions['update'],403);
        $doc=$service->submit($tenant,$user,static::SLUG,'update',$request->all(),$record);
        return back()->with('success',$service->message($doc));
    }

    public function destroy(Request $request, string $business, int $record, MasterDataApprovalService $service)
    {
        [$tenant,$user,,$permissions]=$this->context($request);
        abort_unless($permissions['delete'],403);
        $doc=$service->submit($tenant,$user,static::SLUG,'delete',[],$record);
        return back()->with('success',$service->message($doc));
    }
}
