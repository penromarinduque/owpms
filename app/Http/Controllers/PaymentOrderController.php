<?php

namespace App\Http\Controllers;

use App\ElectronicSigratureTrait;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\LtpApplication;
use App\Models\PaymentOrder;
use App\Models\PaymentOrderDetail;
use App\Models\LtpFee;
use App\Models\Signatory;
use App\Models\LtpApplicationProgress;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\Storage;
use App\Helpers\ApplicationHelper;
use App\Models\Counter;
use App\Models\User;
use App\Notifications\LtpApplicationIOPaid;
use App\Notifications\LtpApplicationPaid;
use App\Notifications\PaymentOrderCreated;
use App\Notifications\SignedNotification;
use Barryvdh\DomPDF\Facade\Pdf as FacadePdf;
use Spatie\LaravelPdf\Facades\Pdf;
use Faker\Provider\ar_EG\Payment;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\Rule;

class PaymentOrderController extends Controller
{
    use ElectronicSigratureTrait;
    
    public function index(Request $request) {
        Gate::authorize('viewAny', PaymentOrder::class);

        $sortBy = $request->input("sort_by") ? $request->input("sort_by") : "order_number";
        $sortOrder = $request->input("sort_order") ? $request->input("sort_order") : "asc";

        $query = PaymentOrder::query()->with([
            'details'
        ]);

        if($request->has('search') && $request->search != '') {
            $search = $request->search;
            $query->where('order_number', 'like', '%' . $search . '%')
            ->orWhere(function($q) use ($search) {
                $q->whereHas('ltpApplication.permittee.user.personalInfo', function($q2) use ($search) {
                    $q2->where('first_name', 'like', '%' . $search . '%')
                    ->orWhere('last_name', 'like', '%' . $search . '%')
                    ->orWhere('middle_name', 'like', '%' . $search . '%');
                });
            });
        }


        $paymentOrders = $query->orderBy($sortBy, $sortOrder)->paginate(20);

        return view('admin.payment_order.index', [
            'paymentOrders' => $paymentOrders
        ]);
    }

    public function create(Request $request, string $id) {
        $_ltp_application = new LtpApplication;
        $_ltp_fee = new LtpFee;
        $_user = new User();

        $ltp_application_id = Crypt::decryptString($id);
        $ltp_application = LtpApplication::query()->with(["permittee.user"])->find($ltp_application_id);
        $ltp_fee = $_ltp_fee->getActiveFee();

        Gate::authorize('generatePaymentOrder', $ltp_application);

        $prepare_signatory = Signatory::where([
            'generated_document_type_id' => 2,
            'signatory_role_id' => 1
        ]);

        $approve_signatory = Signatory::where([
            'generated_document_type_id' => 2,
            'signatory_role_id' => 2
        ]);

        if(!$ltp_fee) {
            return redirect()->back()->with('error', 'No active fee found!');
        }

        return view('admin.payment_order.create', [
            '_ltp_application' => $_ltp_application,
            'ltp_application' => $ltp_application,
            'ltp_fee' => $ltp_fee,
            '_user' => $_user,
            'signatories' => [
                'prepare' => $prepare_signatory->first(),
                'approve' => $approve_signatory->first()
            ]
        ]);
    }

    public function printBillingStatementTemplate($id) {
        $id = Crypt::decryptString($id);
        $query = PaymentOrder::query()
        ->where('id', $id);
        $paymentOrder = $query->first();
        $view = FacadePdf::loadView('admin.payment_order.billing-statement-pdf', [
            'payment_order' => $paymentOrder,
            "ltp_application" => $paymentOrder->ltpApplication,
            "ltp_fee" => $paymentOrder->ltpFee,
            'approved_by' => User::find($paymentOrder->approved_by),
            'prepared_by' => User::find($paymentOrder->prepared_by),
            'oop_approved_by' => User::find($paymentOrder->oop_approved_by),
        ]);
        $view->setPaper('letter', 'portrait');
        return $view->stream('payment_order.pdf');
    }

    public function printOopTemplate($id) {
        $id = Crypt::decryptString($id);
        $query = PaymentOrder::query()
        ->with([
            'details',
            'ltpApplication.permittee.user',
            'ltpFee'
        ])
        ->where('id', $id);
        $paymentOrder = $query->first();
        // return view('admin.payment_order.oop-pdf', [
        //     'payment_order' => $paymentOrder,
        //     "ltp_application" => $paymentOrder->ltpApplication,
        //     "ltp_fee" => $paymentOrder->ltpFee,
        //     'approved_by' => User::find($paymentOrder->approved_by),
        //     'prepared_by' => User::find($paymentOrder->prepared_by),
        //     'oop_approved_by' => User::find($paymentOrder->oop_approved_by),
            
        // ]);
        // return "asd";
        $view = FacadePdf::loadView('admin.payment_order.oop-pdf', [
            'payment_order' => $paymentOrder,
            "ltp_application" => $paymentOrder->ltpApplication,
            "ltp_fee" => $paymentOrder->ltpFee,
            'approved_by' => User::find($paymentOrder->approved_by),
            'prepared_by' => User::find($paymentOrder->prepared_by),
            'oop_approved_by' => User::find($paymentOrder->oop_approved_by),
            
        ]);
        $view->setPaper('letter', 'landscape');
        return $view->stream('payment_order.pdf');
    }

    public function store(Request $request) {
        //
        return DB::transaction(function () use ($request) {
            //
            $request->validate([
                'ltp_fee_id' => 'required',
                'ltp_application_id' => 'required',
                'prepared_by' => 'required',
                'approved_by' => 'required',
                'oop_approved_by' => 'required'
            ]);

            $ltp_application = LtpApplication::find($request->ltp_application_id);

            Gate::authorize('generatePaymentOrder', $ltp_application);

            $year = date('Y');  
            $latest = PaymentOrder::where('year', $year)->orderBy('no', 'DESC')->first();
            $no = $latest ? $latest->no + 1 : Counter::where("year", $year)->first()->billing_statement;
            $bill_no = $year."-".date('m-').str_pad($no, 5, '0', STR_PAD_LEFT);

            $paymentOrder = PaymentOrder::create([
                'ltp_application_id' => $request->ltp_application_id,
                'ltp_fee_id' => $request->ltp_fee_id,
                'order_number' => $bill_no,
                'year' => $year,
                'no' => $no,
                'status' => PaymentOrder::STATUS_PENDING,
                'payment_method' => PaymentOrder::PAYMENT_METHOD_CASH,
                'issued_date' => now(),
                'prepared_by' => $request->prepared_by,
                'approved_by' => $request->approved_by,
                'oop_approved_by' => $request->oop_approved_by,
                'prepared_by_position' => User::find($request->prepared_by)->empPosition ? User::find($request->prepared_by)->empPosition->position : '',
                'approved_by_position' => User::find($request->approved_by)->empPosition ? User::find($request->approved_by)->empPosition->position : '',
                'oop_approved_by_position' => User::find($request->oop_approved_by)->empPosition ? User::find($request->oop_approved_by)->empPosition->position :'',
                'address' => $ltp_application->permittee->user->personalInfo->address,
            ]);

            $fee = LtpFee::find($request->ltp_fee_id);

            $payment_order = PaymentOrderDetail::create([
                'payment_order_id' => $paymentOrder->id,
                'item_description' => $fee->fee_name,
                'legal_basis' => $fee->legal_basis
            ]);

            $ltp_application->application_status = LtpApplication::STATUS_PAYMENT_IN_PROCESS;
            $ltp_application->save();

            LtpApplicationProgress::create([
                "ltp_application_id" => $request->ltp_application_id,
                "user_id" => auth()->user()->id,
                "status" => LtpApplicationProgress::STATUS_PAYMENT_IN_PROCESS,
                "description" => "Order of Payment has been prepared by " . auth()->user()->personalInfo->getFullNameAttribute(),
            ]);

            // return $paymentOrder->preparedBy;
            Notification::send($paymentOrder->ltpApplication->permittee->user, new PaymentOrderCreated($paymentOrder));
            Notification::send($paymentOrder->preparedBy, new SignedNotification(route('for-signatures.index', ['type' => "payment_order"]), 'Payment Order for LTP Application '. $paymentOrder->ltpApplication->application_no . ' has been created and is awaiting your signature.'));
            
            return redirect()->route('paymentorder.show', ['id' => Crypt::encryptString($paymentOrder->id)])->with('success', 'Order of Payment created successfully!');
        });
    }

    public function print($id) {
        
        $paymentOrder = PaymentOrder::query()->with([
            'details',
            'ltpApplication.permittee.user',
            'ltpFee'
        ])->find(Crypt::decryptString($id));

        return view('admin.payment_order.print', [
            'paymentOrder' => $paymentOrder
        ]);
    }

    // remove for full online signing
    // public function upload(Request $request, string $id)
    // {
    //     // Validate before transaction
    //     // Validate with error bag
    //     $validator = Validator::make($request->all(), [
    //         'document_file' => 'required|mimes:pdf|max:1024'
    //     ], [], [
    //         'document_file' => 'document file'
    //     ]);

    //     if($validator->fails()) {
    //         return redirect()->back()->withErrors($validator, 'upload')->withInput()->with('error', 'Failed to upload document');
    //     }

    //     return DB::transaction(function () use ($request, $id) {
    //         $decryptedId = Crypt::decryptString($id);
    //         $paymentOrder = PaymentOrder::findOrFail($decryptedId); // Fail if not found

    //         $filename = 'payment_order_' . $paymentOrder->id . '.pdf';
    //         $statement_filename = 'billing_statement_' . $paymentOrder->id . '.pdf';
    //         $path = $request->file('document_file')->storeAs('payment_order', $filename);
    //         $path2 = $request->file('billing_statement_file')->storeAs('billing_statemenet', $statement_filename);

    //         $paymentOrder->update(['document' => $path]);
    //         $paymentOrder->update(['billing_statement_doc' => $path2]);

    //         $ltpApplication = LtpApplication::find($paymentOrder->ltp_application_id);

    //         LtpApplicationProgress::create([
    //             "ltp_application_id" => $paymentOrder->ltp_application_id,
    //             "user_id" => auth()->user()->id,
    //             'description' => "Signed Order of Payment has been uploaded by " . auth()->user()->personalInfo->getFullNameAttribute(),
    //             "status" => LtpApplicationProgress::STATUS_PAYMENT_IN_PROCESS
    //         ]);

    //         return redirect()->route('paymentorder.index')->with('success', 'Document uploaded successfully');
    //     });
    // }

    public function download(string $id, string $type) {
        $paymentOrder = PaymentOrder::query()->with([
            'details',
            'ltpApplication.permittee.user',
            'ltpFee'
        ])->find(Crypt::decryptString($id));

        if($type == 'payment_order') {
            return Storage::download($paymentOrder->document, 'Payment Order No. ' . $paymentOrder->order_number . '.pdf');
        }
        if($type == 'billing_statement') {
            return Storage::download($paymentOrder->billing_statement_doc, 'Billing Statement No. ' . $paymentOrder->order_number . '.pdf');
        }
        return Storage::download($paymentOrder->document, 'Payment Order No. ' . $paymentOrder->order_number . '.pdf');
        
    }
    
    public function show(string $id) {
        $_helper = new ApplicationHelper;

        Gate::authorize('viewAny', PaymentOrder::class);

        $paymentOrder = PaymentOrder::query()->with([
            'details',
            'ltpApplication.permittee.user',
            'ltpFee'
        ])->find(Crypt::decryptString($id));

        $prefix = now()->format('Y-m'); // "2026-10"

        $year = now()->format('Y'); // e.g., "2026"
        $month = now()->format('m'); // e.g., "10"

        // Find the last serial number generated in the current year
        $latestSerialNumber = PaymentOrder::query()
            ->where('serial_number', 'like', $year . '-%')
            ->latest('id') // Always sort by ID to get the chronologically latest record
            ->value('serial_number');

        if ($latestSerialNumber) {
            // Extract the sequence digits after the final hyphen
            $lastNumber = (int) substr($latestSerialNumber, strrpos($latestSerialNumber, '-') + 1);
            $nextNumber = $lastNumber + 1;
        } else {
            // First record of the year
            $nextNumber = Counter::where('year', $year)->first()->payment_order;
        }

        // Result format: 2026-10-0001 (Year - Current Month - Year-to-date Sequence)
        $nextSerialNumber = sprintf('%s-%s-%04d', $year, $month, $nextNumber);

        return view('admin.payment_order.show', [
            'paymentOrder' => $paymentOrder,
            'nextSerialNumber' => $nextSerialNumber,
            '_helper' => $_helper
        ]);
    }

    public function view(Request $request, string $id) {
        $application = LtpApplication::find(Crypt::decryptString($id));
        $paymentOrder = $application->paymentOrder;
        $type = $request->has('type') ? $request->type : 'payment_order';
        Gate::authorize('view', $paymentOrder);
        
        // if(!Gate::allows('view-payment-order', $paymentOrder)) {
        //     return redirect()->back()->with('error', 'You are not authorized to view this document');
        // }

        $s3Path = ($type == 'billing_statement') 
            ? "billing_statemenet/billing_statement_{$paymentOrder->id}.pdf"
            : "payment_order/payment_order_{$paymentOrder->id}.pdf";

        return Storage::disk('s3')->download($s3Path);
    }

    public function update(Request $request, string $payment_order_id) {

        //
        $validator = Validator::make($request->all(), [
            'status' => 'required|in:cancelled,paid',
            'or_no' => 'required_if:status,paid|unique:payment_orders,payment_reference,',
            'receipt' => 'required_if:status,paid',
            'payment_date' => 'required|date',
            // 'serial_no' => 'required_if:status,paid|max:255'
        ]);

        if ($validator->fails()) {
            return redirect()->back()->withErrors($validator, 'updatePayment')->withInput();
        }

        try {
            return DB::transaction(function () use ($request, $payment_order_id) {
                $paymentOrder = PaymentOrder::find(Crypt::decryptString($payment_order_id));

                Gate::authorize('updatePayment', $paymentOrder);

                $file = $request->file('receipt');

                $filename = $paymentOrder->ltp_application_id . '.' . $file->getClientOriginalExtension();

                $path = $file->storeAs('receipts', $filename);

                $paymentOrder->update([
                    'status' => $request->status,
                    'payment_reference' => $request->or_no,
                    'receipt_url' => $path,
                    'payment_date' => $request->payment_date,
                    // 'serial_number' => $request->serial_no
                ]);
                
                // update application progress
                if($request->status == PaymentOrder::STATUS_PAID) {
                    $ltpApplication = $paymentOrder->ltpApplication;
                    $ltpApplication->update([
                        'application_status' => LtpApplication::STATUS_PAID
                    ]);
                    LtpApplicationProgress::create([
                        "ltp_application_id" => $paymentOrder->ltp_application_id,
                        "user_id" => auth()->user()->id,
                        'description' => "Payment has been completed.",
                        "status" => LtpApplicationProgress::STATUS_PAID
                    ]);
                    Notification::send($paymentOrder->ltpApplication->permittee->user, new LtpApplicationPaid($paymentOrder->ltpApplication));
                    Notification::send($paymentOrder->ltpApplication->ioUser, new LtpApplicationIOPaid($paymentOrder->ltpApplication));
                }

                return redirect()->back()->with('success', 'Payment updated successfully');
            });
        } catch (\Exception $e) {
            return redirect()->back()->with('error', 'An error occurred: ' . $e->getMessage());
        }        
    }

    public function viewReceipt(string $id) {
        try {
            $paymentOrder = PaymentOrder::find(Crypt::decryptString($id));
            $ltp_application = $paymentOrder->ltpApplication;

            Gate::authorize('viewReceipt', $paymentOrder);

            return Storage::response($paymentOrder->receipt_url);
            
        } catch (\Throwable $th) {
            return redirect()->back()->with('error', $th->getMessage());
        }
    }   

    public function encodeSerialNo(Request $request, string $id) {
        $paymentOrder = PaymentOrder::find(Crypt::decryptString($id));

        Gate::authorize('encodeSerialNo', $paymentOrder);

        $validation = Validator::make($request->all(), [
            'serial_no' => [
                'required',
                'max:255',
                Rule::unique('payment_orders', 'serial_number')->ignore($paymentOrder->id),
            ]
        ]);

        if($validation->fails()) {
            return redirect()->back()->withErrors($validation, 'updateSerialNo')->withInput();
        }

        return DB::transaction(function () use ($request, $paymentOrder) {
            $paymentOrder->update([
                'serial_number' => $request->serial_no,
            ]);

            LtpApplicationProgress::create([
                "ltp_application_id" => $paymentOrder->ltp_application_id,
                "user_id" => auth()->user()->id,
                'description' => "Serial Number has been encoded by " . auth()->user()->personalInfo->getFullNameAttribute(),
                "status" => LtpApplicationProgress::STATUS_PAYMENT_IN_PROCESS
            ]);

            Notification::send($paymentOrder->oopApprovedBy, new SignedNotification(route('for-signatures.index', ['type' => "payment_order"]), 'Serial Number for paymenr order '. $paymentOrder->order_number . ' has been encoded by ' . auth()->user()->personalInfo->getFullNameAttribute(). ' and is ready for your signature.'));

            return redirect()->back()->with('success', 'Serial Number encoded successfully');
        });
    }

    public function viewBillingStatement(Request $request, $id) {
        $paymentOrder = PaymentOrder::find(Crypt::decryptString($id));

        $preparedBySignatureUrl = null;
        if($paymentOrder->prepared_signed) {
            $prepared_by = $paymentOrder->preparedBy;
            $preparedByUrl = Storage::disk('s3')->temporaryUrl('signatures/' . $prepared_by->getSignature()->signature, now()->addMinutes(30));
            $preparedBySignature = $this->getElectronicSignature(
                $prepared_by->personalInfo->first_name . " " . $prepared_by->personalInfo->middle_name . " " . $prepared_by->personalInfo->last_name,
                $prepared_by->empPosition->position,
                $preparedByUrl,
                $paymentOrder->order_number,
                "7",
                $paymentOrder->id,
                $paymentOrder->preparedBy->id,
                null
            );
            $preparedBySignatureUrl = 'data:image/png;base64,' . base64_encode($preparedBySignature->body());
        }
        
        $approvedBySignatureUrl = null;
        if($paymentOrder->approved_signed) {
            $approved_by = $paymentOrder->approvedBy;
            $approvedByUrl = Storage::disk('s3')->temporaryUrl('signatures/' . $approved_by->getSignature()->signature, now()->addMinutes(30));
            $approvedBySignature = $this->getElectronicSignature(
                $approved_by->personalInfo->first_name . " " . $approved_by->personalInfo->middle_name . " " . $approved_by->personalInfo->last_name,
                $approved_by->empPosition->position,
                $approvedByUrl,
                $paymentOrder->order_number,
                "7",
                $paymentOrder->id,
                $paymentOrder->approvedBy->id,
                null
            );
            $approvedBySignatureUrl = 'data:image/png;base64,' . base64_encode($approvedBySignature->body());
        }

        // Storage::disk('s3')->exists("generated_signatures/{$paymentOrder->approved_signed}") ? Storage::disk('s3')->temporaryUrl("generated_signatures/{$paymentOrder->approved_signed}", now()->addMinutes(30)) : null;
        return Pdf::view('pdfs.billing-statement-pdf', [
            "ltp_application" => $paymentOrder->ltpApplication,
            'payment_order' => $paymentOrder,
            'preparedByUrl' => $preparedBySignatureUrl,
            'approvedByUrl' => $approvedBySignatureUrl,
            "ltp_fee" => $paymentOrder->ltpFee,
            "prepared_by" => $paymentOrder->preparedBy,
            "approved_by" => $paymentOrder->approvedBy
        ])
        ->waitUntilReady();
    }

    public function viewPaymentOrder(Request $request, $id) {
        $paymentOrder = PaymentOrder::find(Crypt::decryptString($id));
        
        $approvedBySignatureUrl = null;
        if($paymentOrder->oop_approved_signed){
            // return redirect()->back()->with('error', 'OOP Approver has not signed the payment order yet.');
            $oop_approved_by = $paymentOrder->oopApprovedBy;
            $oopApproverUrl = Storage::disk('s3')->temporaryUrl("signatures/" . $paymentOrder->oopApprovedBy->getSignature()->signature, now()->addMinutes(30));
            $oopApproverSignature = $this->getElectronicSignature(
                $paymentOrder->oopApprovedBy->personalInfo->first_name . " " . $paymentOrder->oopApprovedBy->personalInfo->middle_name . " " . $paymentOrder->oopApprovedBy->personalInfo->last_name,
                $paymentOrder->oopApprovedBy->empPosition->position,
                $oopApproverUrl,
                $paymentOrder->serial_number,
                "6",
                $paymentOrder->id,
                $paymentOrder->oopApprovedBy->id,
                null
            );
            $approvedBySignatureUrl = 'data:image/png;base64,' . base64_encode($oopApproverSignature->body());
        }
        
        $pdf = Pdf::view('pdfs.oop-pdf', [
                "ltp_application" => $paymentOrder->ltpApplication,
                'payment_order' => $paymentOrder,
                'oopApproverUrl' => $approvedBySignatureUrl,
                "ltp_fee" => $paymentOrder->ltpFee,
                "oop_approved_by" => $paymentOrder->oopApprovedBy
            ])
            ->paperSize(8.5, 13, 'in')
            ->landscape()
            ->waitUntilReady();
        $pdf->disk('s3')->save("payment_order/payment_order_" . $paymentOrder->id . ".pdf");

        return $pdf;
    }
}
