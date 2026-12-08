<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\OrderResource;
use Illuminate\Http\Request;

class OrderController extends Controller
{
    /** The signed-in user's orders, newest first. Create/pay/show arrive with checkout. */
    public function index(Request $request)
    {
        return OrderResource::collection($request->user()->orders()->latest()->get());
    }
}
