<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\PaymentOrder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class IssuedOrController extends Controller
{
    //
    public function index(Request $request)
    {
        Gate::authorize('viewIssuedOr', PaymentOrder::class);
        $sortBy = $request->input("sort_by") ? $request->input("sort_by") : "order_number";
        $sortOrder = $request->input("sort_order") ? $request->input("sort_order") : "asc";
        $query = PaymentOrder::query();

        if($request->has('search') && $request->search != '') { 
            $query->where('order_number', 'like', '%' . $request->search . '%')
            ->orWhere(function($q) use ($request) {
                $q->whereHas('ltpApplication.permittee.user.personalInfo', function($q2) use ($request) {
                    $q2->where('first_name', 'like', '%' . $request->search . '%')
                    ->orWhere('last_name', 'like', '%' . $request->search . '%')
                    ->orWhere('middle_name', 'like', '%' . $request->search . '%');
                });
            });
        }
        $payment_orders = $query->where([
            'status' => PaymentOrder::STATUS_PAID
        ])
        ->orderBy($sortBy, $sortOrder)
        ->paginate(20);

        return view('admin.payment_order.issued-or', [
            'payment_orders' => $payment_orders
        ]);
    }
}
