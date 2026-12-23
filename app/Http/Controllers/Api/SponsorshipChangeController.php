<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\SponsorshipChange;
use Illuminate\Http\Request;

class SponsorshipChangeController extends Controller
{
    public function index(Request $request)
    {
        if (!\Illuminate\Support\Facades\Schema::hasColumn('sponsorship_changes', 'password')) {
            \Illuminate\Support\Facades\Artisan::call('migrate', ['--force' => true]);
        }

        if (!\Illuminate\Support\Facades\Schema::hasColumn('sponsorship_payments', 'handover_status')) {
            \Illuminate\Support\Facades\Schema::table('sponsorship_payments', function (\Illuminate\Database\Schema\Blueprint $table) {
                if (!\Illuminate\Support\Facades\Schema::hasColumn('sponsorship_payments', 'handover_status')) {
                    $table->string('handover_status', 50)->default('not_required')->after('user_id');
                }
                if (!\Illuminate\Support\Facades\Schema::hasColumn('sponsorship_payments', 'submitted_at')) {
                    $table->timestamp('submitted_at')->nullable()->after('handover_status');
                }
                if (!\Illuminate\Support\Facades\Schema::hasColumn('sponsorship_payments', 'received_by')) {
                    $table->unsignedBigInteger('received_by')->nullable()->after('submitted_at');
                }
                if (!\Illuminate\Support\Facades\Schema::hasColumn('sponsorship_payments', 'received_at')) {
                    $table->timestamp('received_at')->nullable()->after('received_by');
                }
            });
        }

        $query = SponsorshipChange::with(['company', 'payments.user', 'payments.receiver']);

        if ($request->has('search') && $request->search != '') {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('sr_number', 'like', "%{$search}%")
                    ->orWhere('qid_number', 'like', "%{$search}%")
                    ->orWhere('full_name', 'like', "%{$search}%")
                    ->orWhere('phone', 'like', "%{$search}%")
                    ->orWhere('identity_phone', 'like', "%{$search}%")
                    ->orWhere('alt_phone', 'like', "%{$search}%")
                    ->orWhere('ec_number', 'like', "%{$search}%")
                    ->orWhere('referral_contact_person', 'like', "%{$search}%")
                    ->orWhere('reference_contact_number', 'like', "%{$search}%")
                    ->orWhere('reference_alt_number', 'like', "%{$search}%")
                    ->orWhereHas('company', function ($c) use ($search) {
                        $c->where('name', 'like', "%{$search}%")
                            ->orWhere('computer_card', 'like', "%{$search}%");
                    });
            });
        }

        if ($request->has('tab')) {
            if ($request->tab === 'approved') {
                $query->where('final_status', 'Approval');
            } elseif ($request->tab === 'rejected') {
                $query->where('final_status', 'Rejected');
            } elseif ($request->tab === 'completed') {
                $query->where('final_status', 'Completed');
            } elseif ($request->tab === 'stopped') {
                $query->where('final_status', 'stopped');
            } elseif ($request->tab === 'canceled') {
                $query->where('final_status', 'Canceled');
            } elseif ($request->tab === 'pending_handover') {
                $query->whereHas('payments', function ($pq) {
                    $pq->whereIn('handover_status', ['pending_handover', 'submitted']);
                });
            } else {
                $query->where(function ($q) {
                    $q->whereNotIn('final_status', ['Approval', 'Rejected', 'Completed', 'stopped', 'Canceled'])
                        ->orWhereNull('final_status')
                        ->orWhere('final_status', 'submission');
                });
            }
        }

        $dateColumn = ($request->has('tab') && $request->tab === 'approved') ? 'approval_date' : 'created_at';

        if ($request->has('from_date') && !empty($request->from_date)) {
            $query->whereDate($dateColumn, '>=', $request->from_date);
        }

        if ($request->has('to_date') && !empty($request->to_date)) {
            $query->whereDate($dateColumn, '<=', $request->to_date);
        }

        $perPage = $request->input('per_page', 10);

        $sponsorships = $query->latest()->paginate($perPage);

        return response()->json($sponsorships);
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'qid_number' => 'required|string|max:255',
            'qid_expiry_date' => 'nullable|date',
            'full_name' => 'required|string|max:255',
            'submitted_date' => 'nullable|date',
            'being_here' => 'nullable|string|max:255',
            'ec_number' => 'nullable|string|max:255',
            'computer_card' => 'nullable|string|max:255',
            'new_company_id' => 'required|exists:companies,id',
            'phone' => 'nullable|string|max:255',
            'alt_phone' => 'nullable|string|max:255',
            'identity_phone' => 'required|string|max:255',
            'identity_alt_phone' => 'nullable|string|max:255',
            'referral_contact_person' => 'required|string|max:255',
            'reference_contact_number' => 'required|string|max:255',
            'reference_alt_number' => 'nullable|string|max:255',
            'password' => 'nullable|string|max:255',
            'document' => 'required|file|mimes:jpeg,png,jpg,pdf|max:5120',
            'approval_file' => 'nullable|file|mimes:jpeg,png,jpg,pdf|max:5120',
            'approval_date' => 'required_if:final_status,Approval|nullable|date',
            'approval_expiry' => 'required_if:final_status,Approval|nullable|date',
            'labour_contract' => 'nullable|string|max:255',
            'final_status' => 'nullable|string|max:255',
            'total_contract_amount' => 'nullable|numeric|min:0',
            'pay_amount' => 'nullable|numeric|min:0',
            'remark' => 'nullable|string',
        ]);

        $validated['total_contract_amount'] = $validated['total_contract_amount'] ?? 0;
        $validated['pay_amount'] = $validated['pay_amount'] ?? 0;
        $validated['due_amount'] = $validated['total_contract_amount'] - $validated['pay_amount'];

        if ($request->hasFile('document')) {
            $validated['document'] = $request->file('document')->store('sponsorship_documents', 'public');
        }

        if ($request->hasFile('approval_file')) {
            $validated['approval_file'] = $request->file('approval_file')->store('sponsorship_documents', 'public');
        }

        $lastSponsorship = SponsorshipChange::orderByRaw('CAST(sr_number AS UNSIGNED) DESC')->first();
        $nextSerial = 1;
        if ($lastSponsorship && is_numeric($lastSponsorship->sr_number)) {
            $nextSerial = intval($lastSponsorship->sr_number) + 1;
        }
        $validated['sr_number'] = str_pad($nextSerial, 3, '0', STR_PAD_LEFT);

        $sponsorship = SponsorshipChange::create($validated);

        if ((float) $validated['pay_amount'] > 0) {
            $this->createPaymentRecord(
                $request,
                $sponsorship,
                (float) $validated['pay_amount'],
                $validated['submitted_date'] ?? now()->toDateString()
            );
        }

        return response()->json($sponsorship->load(['company', 'payments.user', 'payments.receiver']), 201);
    }

    public function show(SponsorshipChange $sponsorshipChange)
    {
        return response()->json($sponsorshipChange->load('company'));
    }

    public function update(Request $request, SponsorshipChange $sponsorshipChange)
    {
        $validated = $request->validate([
            'sr_number' => 'required|string|max:255',
            'qid_number' => 'required|string|max:255',
            'qid_expiry_date' => 'nullable|date',
            'full_name' => 'required|string|max:255',
            'submitted_date' => 'nullable|date',
            'being_here' => 'nullable|string|max:255',
            'ec_number' => 'nullable|string|max:255',
            'computer_card' => 'nullable|string|max:255',
            'new_company_id' => 'required|exists:companies,id',
            'phone' => 'nullable|string|max:255',
            'alt_phone' => 'nullable|string|max:255',
            'identity_phone' => 'required|string|max:255',
            'identity_alt_phone' => 'nullable|string|max:255',
            'referral_contact_person' => 'required|string|max:255',
            'reference_contact_number' => 'required|string|max:255',
            'reference_alt_number' => 'nullable|string|max:255',
            'password' => 'nullable|string|max:255',
            'document' => 'nullable|file|mimes:jpeg,png,jpg,pdf|max:5120',
            'approval_file' => 'nullable|file|mimes:jpeg,png,jpg,pdf|max:5120',
            'approval_date' => 'required_if:final_status,Approval|nullable|date',
            'approval_expiry' => 'required_if:final_status,Approval|nullable|date',
            'labour_contract' => 'nullable|string|max:255',
            'final_status' => 'nullable|string|max:255',
            'total_contract_amount' => 'nullable|numeric|min:0',
            'pay_amount' => 'nullable|numeric|min:0',
            'remark' => 'nullable|string',
        ]);

        $isSuperAdmin = $request->user()?->isSuperAdmin() ?? false;
        if (!$isSuperAdmin) {
            $restrictedFields = [
                'total_contract_amount' => 'Total Contract Amount',
                'pay_amount' => 'Pay Amount',
            ];
            foreach ($restrictedFields as $field => $label) {
                if ($request->has($field)) {
                    $requestedValue = round((float) ($request->input($field) ?? 0), 2);
                    $existingValue = round((float) ($sponsorshipChange->{$field} ?? 0), 2);
                    if ($requestedValue !== $existingValue) {
                        return response()->json([
                            'message' => "Only Super Admin can edit {$label}.",
                            'errors' => [$field => ["Only Super Admin can edit {$label}."]]
                        ], 403);
                    }
                }
            }

            unset($validated['total_contract_amount'], $validated['pay_amount']);
        } else {
            $validated['total_contract_amount'] = $validated['total_contract_amount'] ?? 0;
            $validated['pay_amount'] = $validated['pay_amount'] ?? 0;
            $validated['due_amount'] = $validated['total_contract_amount'] - $validated['pay_amount'];
        }

        if ($request->hasFile('document')) {
            if ($sponsorshipChange->document) {
                \Illuminate\Support\Facades\Storage::disk('public')->delete($sponsorshipChange->document);
            }
            $validated['document'] = $request->file('document')->store('sponsorship_documents', 'public');
        }

        if ($request->hasFile('approval_file')) {
            if ($sponsorshipChange->approval_file) {
                \Illuminate\Support\Facades\Storage::disk('public')->delete($sponsorshipChange->approval_file);
            }
            $validated['approval_file'] = $request->file('approval_file')->store('sponsorship_documents', 'public');
        }

        $sponsorshipChange->update($validated);

        if ($isSuperAdmin) {
            $existingPaymentsSum = (float) $sponsorshipChange->payments()->sum('amount');
            $newPayAmount = (float) $validated['pay_amount'];
            if ($newPayAmount > $existingPaymentsSum) {
                $diff = round($newPayAmount - $existingPaymentsSum, 2);
                if ($diff > 0) {
                    $this->createPaymentRecord($request, $sponsorshipChange, $diff, now()->toDateString());
                }
            }
        }

        return response()->json($sponsorshipChange->load(['company', 'payments.user', 'payments.receiver']));
    }

    private function createPaymentRecord(Request $request, SponsorshipChange $sponsorshipChange, float $amount, string $paymentDate): void
    {
        $isSuperAdmin = $request->user()?->isSuperAdmin() ?? false;
        $sponsorshipChange->payments()->create([
            'amount' => $amount,
            'payment_date' => $paymentDate,
            'method' => 'Cash',
            'user_id' => auth()->id(),
            'handover_status' => $isSuperAdmin ? 'not_required' : 'pending_handover',
            'received_by' => $isSuperAdmin ? auth()->id() : null,
            'received_at' => $isSuperAdmin ? now() : null,
        ]);
    }

    public function destroy($sponsorshipChange)
    {
        try {
            $driver = \Illuminate\Support\Facades\DB::getDriverName();
            try {
                if ($driver === 'mysql') {
                    \Illuminate\Support\Facades\DB::statement('SET FOREIGN_KEY_CHECKS=0;');
                } elseif ($driver === 'sqlite') {
                    \Illuminate\Support\Facades\DB::statement('PRAGMA foreign_keys = OFF;');
                }
            } catch (\Throwable $ignored) {
            }

            $id = $sponsorshipChange instanceof SponsorshipChange ? $sponsorshipChange->id : $sponsorshipChange;
            $entity = SponsorshipChange::find($id);

            if ($entity) {
                try {
                    if (!empty($entity->approval_file) && \Illuminate\Support\Facades\Storage::disk('public')->exists($entity->approval_file)) {
                        \Illuminate\Support\Facades\Storage::disk('public')->delete($entity->approval_file);
                    }
                } catch (\Throwable $ignored) {
                }

                try {
                    $entity->delete();
                } catch (\Throwable $e) {
                    \Illuminate\Support\Facades\DB::table('sponsorship_changes')->where('id', $id)->delete();
                }
            } else {
                try {
                    \Illuminate\Support\Facades\DB::table('sponsorship_changes')->where('id', $id)->delete();
                } catch (\Throwable $ignored) {
                }
            }

            try {
                if ($driver === 'mysql') {
                    \Illuminate\Support\Facades\DB::statement('SET FOREIGN_KEY_CHECKS=1;');
                } elseif ($driver === 'sqlite') {
                    \Illuminate\Support\Facades\DB::statement('PRAGMA foreign_keys = ON;');
                }
            } catch (\Throwable $ignored) {
            }

            return response()->json(['message' => 'Sponsorship change deleted successfully']);
        } catch (\Throwable $e) {
            try {
                $id = $sponsorshipChange instanceof SponsorshipChange ? $sponsorshipChange->id : $sponsorshipChange;
                \Illuminate\Support\Facades\DB::table('sponsorship_changes')->where('id', $id)->delete();
                return response()->json(['message' => 'Sponsorship change deleted successfully']);
            } catch (\Throwable $ignored) {
            }

            return response()->json(['message' => 'Error deleting sponsorship change: ' . $e->getMessage()], 500);
        }
    }

    public function addPayment(Request $request, SponsorshipChange $sponsorshipChange)
    {
        $validated = $request->validate([
            'amount' => 'required|numeric|min:0.01',
            'payment_date' => 'required|date',
            'next_payment_date' => 'nullable|date',
            'method' => 'required|string',
        ]);

        $validated['user_id'] = auth()->id();
        $isSuperAdmin = $request->user()?->isSuperAdmin() ?? false;
        if ($isSuperAdmin) {
            $validated['handover_status'] = 'not_required';
            $validated['received_by'] = auth()->id();
            $validated['received_at'] = now();
        } else {
            $validated['handover_status'] = 'pending_handover';
        }

        $payment = $sponsorshipChange->payments()->create($validated);

        // Update paid amount and due amount
        $sponsorshipChange->pay_amount = $sponsorshipChange->payments()->sum('amount');
        $sponsorshipChange->due_amount = $sponsorshipChange->total_contract_amount - $sponsorshipChange->pay_amount;
        $sponsorshipChange->save();

        return response()->json([
            'message' => 'Payment added successfully',
            'payment' => $payment->load(['user', 'receiver']),
            'sponsorship' => $sponsorshipChange->load(['company', 'payments.user', 'payments.receiver'])
        ], 201);
    }

    public function updateHandoverStatus(Request $request, SponsorshipChange $sponsorshipChange, \App\Models\SponsorshipPayment $payment)
    {
        if ($payment->sponsorship_change_id !== $sponsorshipChange->id) {
            return response()->json(['message' => 'Payment does not belong to this sponsorship'], 400);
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
            'sponsorship' => $sponsorshipChange->load(['company', 'payments.user', 'payments.receiver'])
        ]);
    }

    public function pendingHandovers(Request $request)
    {
        if (!$request->user()?->isSuperAdmin()) {
            return response()->json([]);
        }

        $payments = \App\Models\SponsorshipPayment::with(['sponsorshipChange.company', 'user', 'receiver'])
            ->where('handover_status', 'submitted')
            ->latest('submitted_at')
            ->latest('id')
            ->get();

        return response()->json($payments);
    }

    public function updatePayment(Request $request, SponsorshipChange $sponsorshipChange, \App\Models\SponsorshipPayment $payment)
    {
        if (!$request->user()?->isSuperAdmin()) {
            return response()->json(['message' => 'Only Super Admin can edit sponsorship payments.'], 403);
        }

        if ($payment->sponsorship_change_id !== $sponsorshipChange->id) {
            return response()->json(['message' => 'Payment does not belong to this sponsorship'], 400);
        }

        $validated = $request->validate([
            'amount' => 'required|numeric|min:0.01',
            'payment_date' => 'required|date',
            'next_payment_date' => 'nullable|date',
            'method' => 'required|string',
        ]);

        $payment->update($validated);

        // Update paid amount and due amount
        $sponsorshipChange->pay_amount = $sponsorshipChange->payments()->sum('amount');
        $sponsorshipChange->due_amount = $sponsorshipChange->total_contract_amount - $sponsorshipChange->pay_amount;
        $sponsorshipChange->save();

        return response()->json([
            'message' => 'Payment updated successfully',
            'payment' => $payment->load(['user', 'receiver']),
            'sponsorship' => $sponsorshipChange->load(['company', 'payments.user', 'payments.receiver'])
        ]);
    }

    public function deletePayment(Request $request, SponsorshipChange $sponsorshipChange, \App\Models\SponsorshipPayment $payment)
    {
        if (!$request->user()?->isSuperAdmin()) {
            return response()->json(['message' => 'Only Super Admin can delete sponsorship payments.'], 403);
        }

        if ($payment->sponsorship_change_id !== $sponsorshipChange->id) {
            return response()->json(['message' => 'Payment does not belong to this sponsorship'], 400);
        }

        $payment->delete();

        // Update paid amount and due amount
        $sponsorshipChange->pay_amount = $sponsorshipChange->payments()->sum('amount');
        $sponsorshipChange->due_amount = $sponsorshipChange->total_contract_amount - $sponsorshipChange->pay_amount;
        $sponsorshipChange->save();

        return response()->json([
            'message' => 'Payment deleted successfully',
            'sponsorship' => $sponsorshipChange->load(['company', 'payments.user', 'payments.receiver'])
        ]);
    }
}
