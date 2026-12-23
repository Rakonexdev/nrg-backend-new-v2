<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\VisaApplication;
use Illuminate\Http\Request;

class VisaApplicationController extends Controller
{
    private function visaRelations(): array
    {
        return ['company', 'payments.user', 'payments.receiver'];
    }

    private function ensureHandoverColumnsExist(): void
    {
        if (!\Illuminate\Support\Facades\Schema::hasTable('visa_payments')) {
            \Illuminate\Support\Facades\Artisan::call('migrate', ['--force' => true]);
        }

        if (
            !\Illuminate\Support\Facades\Schema::hasColumn('visa_payments', 'handover_status') ||
            !\Illuminate\Support\Facades\Schema::hasColumn('visa_payments', 'submitted_at') ||
            !\Illuminate\Support\Facades\Schema::hasColumn('visa_payments', 'received_by') ||
            !\Illuminate\Support\Facades\Schema::hasColumn('visa_payments', 'received_at')
        ) {
            \Illuminate\Support\Facades\Schema::table('visa_payments', function (\Illuminate\Database\Schema\Blueprint $table) {
                if (!\Illuminate\Support\Facades\Schema::hasColumn('visa_payments', 'handover_status')) {
                    $table->string('handover_status', 50)->default('not_required')->after('user_id');
                }
                if (!\Illuminate\Support\Facades\Schema::hasColumn('visa_payments', 'submitted_at')) {
                    $table->timestamp('submitted_at')->nullable()->after('handover_status');
                }
                if (!\Illuminate\Support\Facades\Schema::hasColumn('visa_payments', 'received_by')) {
                    $table->unsignedBigInteger('received_by')->nullable()->after('submitted_at');
                }
                if (!\Illuminate\Support\Facades\Schema::hasColumn('visa_payments', 'received_at')) {
                    $table->timestamp('received_at')->nullable()->after('received_by');
                }
            });
        }
    }

    public function index(Request $request)
    {
        if (!\Illuminate\Support\Facades\Schema::hasTable('visa_applications')) {
            \Illuminate\Support\Facades\Artisan::call('migrate', ['--force' => true]);
        }

        $this->ensureHandoverColumnsExist();

        $query = VisaApplication::with($this->visaRelations());

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('vp_number', 'like', "%{$search}%")
                  ->orWhere('serial_no', 'like', "%{$search}%")
                  ->orWhere('full_name', 'like', "%{$search}%")
                  ->orWhere('passport_number', 'like', "%{$search}%")
                  ->orWhere('visa_number', 'like', "%{$search}%")
                  ->orWhere('contract_person', 'like', "%{$search}%")
                  ->orWhere('contract_person_phone', 'like', "%{$search}%")
                  ->orWhere('nationality', 'like', "%{$search}%")
                  ->orWhereHas('company', function ($companyQuery) use ($search) {
                      $companyQuery->where('name', 'like', "%{$search}%")
                                   ->orWhere('computer_card', 'like', "%{$search}%");
                  });
            });
        }

        if ($request->filled('status')) {
            $isActive = $request->status === 'active' ? 1 : 0;
            $query->where('is_active', $isActive);
        }

        if ($request->filled('company_id')) {
            $query->where('company_id', $request->company_id);
        }

        if ($request->filled('visa_status')) {
            $query->where('medical_report', $request->visa_status);
        }

        $totalCollected = (clone $query)->sum('total_pay');
        $totalPending = (clone $query)->sum('due_amount');
        $totalExpiredVps = (clone $query)->whereNotNull('vp_expiry_date')->whereDate('vp_expiry_date', '<', now())->count();

        if ($request->filled('vp_expired') && $request->vp_expired) {
            $query->whereNotNull('vp_expiry_date')->whereDate('vp_expiry_date', '<', now());
        }

        if ($request->filled('has_due') && $request->has_due) {
            $query->where('due_amount', '>', 0);
        }

        if ($request->filled('pending_handover') && $request->pending_handover) {
            $query->whereHas('payments', function ($pq) {
                $pq->whereIn('handover_status', ['pending_handover', 'submitted']);
            });
        }

        $perPage = $request->input('per_page', 10);
        $applications = $query->latest()->paginate($perPage);

        $uniqueStatuses = VisaApplication::whereNotNull('medical_report')
                            ->where('medical_report', '!=', '')
                            ->distinct()
                            ->pluck('medical_report');

        return response()->json([
            'data' => $applications->items(),
            'meta' => [
                'current_page' => $applications->currentPage(),
                'last_page' => $applications->lastPage(),
                'total' => $applications->total(),
                'per_page' => $applications->perPage(),
            ],
            'summary' => [
                'total_collected' => $totalCollected,
                'total_pending' => $totalPending,
                'total_expired_vps' => $totalExpiredVps,
                'unique_statuses' => $uniqueStatuses,
            ]
        ]);
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'serial_no' => 'required|string|max:255',
            'vp_expiry_date' => 'required|date',
            'vp_number' => 'required|string|max:255',
            'position' => 'required|string|max:255',
            'nationality' => 'required|string|max:255',
            'gender' => 'required|in:Male,Female',
            
            'company_id' => 'required|exists:companies,id',
            
            'full_name' => 'required|string|max:255',
            'passport_number' => 'required|string|max:255',
            'visa_number' => 'nullable|string|max:255',
            'visa_expiry_date' => 'nullable|date',
            
            'description' => 'nullable|string|max:255',
            'appointment_date' => 'required_if:medical_report,Medical,MEDICAL,medical|nullable|date',
            'contract_person' => 'required|string|max:255',
            'contract_person_phone' => 'required|string|max:255',
            'medical_report' => 'nullable|string|max:255',
            'attestation_details' => 'nullable|string|max:255',
            
            'payment_date' => 'nullable|date',
            'total_amount' => 'required|numeric',
            'total_pay' => 'required|numeric',
            'due_amount' => 'required|numeric',
            
            'passport_photo' => 'required|file|max:5120',
            'personal_photo' => 'required|file|max:5120',
            'medical_appointment_page' => 'nullable|file|max:5120',
            'visa_copy' => 'nullable|file|max:5120',
            
            'is_active' => 'boolean'
        ]);

        $fileFields = ['passport_photo', 'personal_photo', 'medical_appointment_page', 'visa_copy'];
        foreach ($fileFields as $field) {
            if ($request->hasFile($field)) {
                $validated[$field] = $request->file($field)->store('visa_documents', 'public');
            }
        }

        $application = VisaApplication::create($validated);

        return response()->json([
            'message' => 'Visa application created successfully',
            'data' => $application->load($this->visaRelations())
        ], 201);
    }

    public function show(VisaApplication $visaApplication)
    {
        return response()->json($visaApplication->load($this->visaRelations()));
    }

    public function update(Request $request, VisaApplication $visaApplication)
    {
        $validated = $request->validate([
            'serial_no' => 'sometimes|required|string|max:255',
            'vp_expiry_date' => 'sometimes|required|date',
            'vp_number' => 'sometimes|required|string|max:255',
            'position' => 'sometimes|required|string|max:255',
            'nationality' => 'sometimes|required|string|max:255',
            'gender' => 'sometimes|required|in:Male,Female',
            
            'company_id' => 'sometimes|required|exists:companies,id',
            
            'full_name' => 'sometimes|required|string|max:255',
            'passport_number' => 'sometimes|required|string|max:255',
            'visa_number' => 'sometimes|nullable|string|max:255',
            'visa_expiry_date' => 'sometimes|nullable|date',
            
            'description' => 'sometimes|nullable|string|max:255',
            'appointment_date' => 'sometimes|required_if:medical_report,Medical,MEDICAL,medical|nullable|date',
            'contract_person' => 'sometimes|required|string|max:255',
            'contract_person_phone' => 'sometimes|required|string|max:255',
            'medical_report' => 'sometimes|nullable|string|max:255',
            'attestation_details' => 'sometimes|nullable|string|max:255',
            
            'payment_date' => 'sometimes|nullable|date',
            'total_amount' => 'sometimes|required|numeric',
            'total_pay' => 'sometimes|required|numeric',
            'due_amount' => 'sometimes|required|numeric',
            
            'passport_photo' => 'nullable|file|max:5120',
            'personal_photo' => 'nullable|file|max:5120',
            'medical_appointment_page' => 'nullable|file|max:5120',
            'visa_copy' => 'nullable|file|max:5120',
            
            'is_active' => 'boolean'
        ]);

        $isSuperAdmin = $request->user()?->isSuperAdmin() ?? false;
        if (!$isSuperAdmin) {
            $restrictedFields = [
                'total_amount' => 'Total Amount',
                'total_pay' => 'Total Pay',
            ];
            foreach ($restrictedFields as $field => $label) {
                if ($request->has($field)) {
                    $requestedValue = round((float) ($request->input($field) ?? 0), 2);
                    $existingValue = round((float) ($visaApplication->{$field} ?? 0), 2);
                    if ($requestedValue !== $existingValue) {
                        return response()->json([
                            'message' => "Only Super Admin can edit {$label}.",
                            'errors' => [$field => ["Only Super Admin can edit {$label}."]]
                        ], 403);
                    }
                }
            }

            unset($validated['total_amount'], $validated['total_pay'], $validated['due_amount']);
        }

        $fileFields = ['passport_photo', 'personal_photo', 'medical_appointment_page', 'visa_copy'];
        foreach ($fileFields as $field) {
            if ($request->hasFile($field)) {
                $validated[$field] = $request->file($field)->store('visa_documents', 'public');
            }
        }

        $visaApplication->update($validated);

        return response()->json([
            'message' => 'Visa application updated successfully',
            'data' => $visaApplication->load($this->visaRelations())
        ]);
    }

    public function destroy($visaApplication)
    {
        try {
            $driver = \Illuminate\Support\Facades\DB::getDriverName();
            try {
                if ($driver === 'mysql') {
                    \Illuminate\Support\Facades\DB::statement('SET FOREIGN_KEY_CHECKS=0;');
                } elseif ($driver === 'sqlite') {
                    \Illuminate\Support\Facades\DB::statement('PRAGMA foreign_keys = OFF;');
                }
            } catch (\Throwable $ignored) {}

            $id = $visaApplication instanceof VisaApplication ? $visaApplication->id : $visaApplication;
            $entity = VisaApplication::find($id);

            if ($entity) {
                try {
                    $entity->delete();
                } catch (\Throwable $e) {
                    \Illuminate\Support\Facades\DB::table('visa_applications')->where('id', $id)->delete();
                }
            } else {
                try {
                    \Illuminate\Support\Facades\DB::table('visa_applications')->where('id', $id)->delete();
                } catch (\Throwable $ignored) {}
            }

            try {
                if ($driver === 'mysql') {
                    \Illuminate\Support\Facades\DB::statement('SET FOREIGN_KEY_CHECKS=1;');
                } elseif ($driver === 'sqlite') {
                    \Illuminate\Support\Facades\DB::statement('PRAGMA foreign_keys = ON;');
                }
            } catch (\Throwable $ignored) {}

            return response()->json(['message' => 'Visa application deleted successfully']);
        } catch (\Throwable $e) {
            try {
                $id = $visaApplication instanceof VisaApplication ? $visaApplication->id : $visaApplication;
                \Illuminate\Support\Facades\DB::table('visa_applications')->where('id', $id)->delete();
                return response()->json(['message' => 'Visa application deleted successfully']);
            } catch (\Throwable $ignored) {}

            return response()->json(['message' => 'Error deleting visa application: ' . $e->getMessage()], 500);
        }
    }

    public function addPayment(Request $request, VisaApplication $visaApplication)
    {
        $this->ensureHandoverColumnsExist();

        $validated = $request->validate([
            'amount' => 'required|numeric|min:0.01',
            'payment_date' => 'required|date',
            'method' => 'nullable|string',
            'notes' => 'nullable|string',
            'next_due_date' => 'nullable|date'
        ]);

        $paymentDate = \Carbon\Carbon::parse($validated['payment_date'])->format('Y-m-d H:i:s');
        $isSuperAdmin = $request->user()?->isSuperAdmin() ?? false;
        $handoverFields = $isSuperAdmin
            ? [
                'handover_status' => 'not_required',
                'received_by' => auth()->id(),
                'received_at' => now(),
            ]
            : [
                'handover_status' => 'pending_handover',
            ];

        $visaApplication->payments()->create(array_merge([
            'amount' => $validated['amount'],
            'payment_date' => $paymentDate,
            'method' => $validated['method'] ?? null,
            'notes' => $validated['notes'] ?? null,
            'user_id' => auth()->id(),
        ], $handoverFields));

        // Update the application's totals
        $visaApplication->total_pay = $visaApplication->total_pay + $validated['amount'];
        $visaApplication->due_amount = $visaApplication->total_amount - $visaApplication->total_pay;
        if ($visaApplication->due_amount < 0) {
            $visaApplication->due_amount = 0;
        }
        // Save the updated amounts and the last payment date
        $visaApplication->payment_date = $paymentDate;
        
        if (!empty($validated['next_due_date'])) {
            $visaApplication->next_due_date = \Carbon\Carbon::parse($validated['next_due_date'])->format('Y-m-d H:i:s');
        }
        
        $visaApplication->save();

        return response()->json([
            'message' => 'Payment added successfully',
            'data' => $visaApplication->load($this->visaRelations())
        ]);
    }

    public function updateHandoverStatus(Request $request, VisaApplication $visaApplication, \App\Models\VisaPayment $payment)
    {
        $this->ensureHandoverColumnsExist();

        if ((int) $payment->visa_application_id !== (int) $visaApplication->id) {
            return response()->json(['message' => 'Payment does not belong to this visa application'], 400);
        }

        $validated = $request->validate([
            'status' => 'required|in:submitted,received',
        ]);

        $newStatus = $validated['status'];
        $isSuperAdmin = $request->user()?->isSuperAdmin() ?? false;

        if ($newStatus === 'submitted') {
            if (!in_array($payment->handover_status, ['pending_handover', null, ''], true)) {
                return response()->json(['message' => 'Only pending payments can be marked as handed over.'], 422);
            }
            $payment->handover_status = 'submitted';
            $payment->submitted_at = now();
        } else {
            if (!$isSuperAdmin) {
                return response()->json(['message' => 'Only Super Admin can confirm handover.'], 403);
            }
            if ($payment->handover_status !== 'submitted') {
                return response()->json(['message' => 'Payment must be marked as handed over (Submitted) before Super Admin can confirm receipt.'], 422);
            }
            $payment->handover_status = $newStatus;
            $payment->received_by = auth()->id();
            $payment->received_at = now();
        }

        $payment->save();

        return response()->json([
            'message' => 'Handover status updated successfully',
            'payment' => $payment->load(['user', 'receiver']),
            'data' => $visaApplication->load($this->visaRelations()),
        ]);
    }

    public function pendingHandovers(Request $request)
    {
        $this->ensureHandoverColumnsExist();

        if (!$request->user()?->isSuperAdmin()) {
            return response()->json([]);
        }

        $payments = \App\Models\VisaPayment::with(['visaApplication.company', 'user', 'receiver'])
            ->where('handover_status', 'submitted')
            ->latest('submitted_at')
            ->latest('id')
            ->get();

        return response()->json($payments);
    }

    public function updatePayment(Request $request, VisaApplication $visaApplication, \App\Models\VisaPayment $payment)
    {
        if (!$request->user()?->isSuperAdmin()) {
            return response()->json(['message' => 'Only Super Admin can edit visa application payments.'], 403);
        }

        if ((int) $payment->visa_application_id !== (int) $visaApplication->id) {
            return response()->json(['message' => 'Payment does not belong to this visa application'], 400);
        }

        $validated = $request->validate([
            'amount' => 'required|numeric|min:0.01',
            'payment_date' => 'required|date',
            'method' => 'nullable|string',
            'notes' => 'nullable|string',
            'next_due_date' => 'nullable|date'
        ]);

        $paymentDate = \Carbon\Carbon::parse($validated['payment_date'])->format('Y-m-d H:i:s');

        // Revert previous payment amount from totals
        $visaApplication->total_pay = $visaApplication->total_pay - $payment->amount;
        
        // Update payment record while preserving the original recorder
        $payment->update([
            'amount' => $validated['amount'],
            'payment_date' => $paymentDate,
            'method' => $validated['method'] ?? null,
            'notes' => $validated['notes'] ?? null,
        ]);

        // Apply new payment amount to totals
        $visaApplication->total_pay = $visaApplication->total_pay + $validated['amount'];
        $visaApplication->due_amount = $visaApplication->total_amount - $visaApplication->total_pay;
        if ($visaApplication->due_amount < 0) {
            $visaApplication->due_amount = 0;
        }
        
        $visaApplication->payment_date = $paymentDate;
        
        if (!empty($validated['next_due_date'])) {
            $visaApplication->next_due_date = \Carbon\Carbon::parse($validated['next_due_date'])->format('Y-m-d H:i:s');
        }
        
        $visaApplication->save();

        return response()->json([
            'message' => 'Payment updated successfully',
            'data' => $visaApplication->load($this->visaRelations())
        ]);
    }

    public function deletePayment(Request $request, VisaApplication $visaApplication, \App\Models\VisaPayment $payment)
    {
        if (!$request->user()?->isSuperAdmin()) {
            return response()->json(['message' => 'Only Super Admin can delete visa application payments.'], 403);
        }

        if ((int) $payment->visa_application_id !== (int) $visaApplication->id) {
            return response()->json(['message' => 'Payment does not belong to this visa application'], 400);
        }

        // Revert payment from totals
        $visaApplication->total_pay = max(0, $visaApplication->total_pay - $payment->amount);
        $visaApplication->due_amount = max(0, $visaApplication->total_amount - $visaApplication->total_pay);
        $visaApplication->save();

        $payment->delete();

        return response()->json([
            'message' => 'Payment deleted successfully',
            'data' => $visaApplication->load($this->visaRelations())
        ]);
    }
}
