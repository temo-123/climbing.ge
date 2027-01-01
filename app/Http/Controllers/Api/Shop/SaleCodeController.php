<?php

namespace App\Http\Controllers\Api\Shop;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

use App\Models\Shop\Sale_code;
use App\Services\PermissionService;

class SaleCodeController extends Controller
{
    public function get_all_sale_code()
    {
        if ($auth = PermissionService::authorize('sale_code', 'show')) return $auth;

        return Sale_code::latest('id')->get();
    }
}