<?php

namespace App\Http\Controllers\Admin;

use Inertia\Inertia;
use Inertia\Response;
use App\Models\DataPlan;
use App\Models\DataPlanType;
use App\Models\MobileNetwork;
use App\Models\Transaction;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Cache;
use App\Http\Controllers\Controller;
use App\Models\AirtimeToCashTransaction;
use App\Helpers\WalletHelper;
use App\Http\Resources\TransactionResource;
use App\Http\Resources\A2CTransactionResource;
use App\Http\Resources\Admin\AdminTransactionResource;
use App\Models\TransactionArchiveJob;
use App\Jobs\ArchiveTransactionsJob;
use App\Jobs\DeleteTransactionsJob;
use Illuminate\Support\Facades\Request as FilterRequest;

class AdminTransactionController extends Controller
{
    private function isTopify(): bool
    {
        return filter_var(config('app.is_topify', true), FILTER_VALIDATE_BOOLEAN);
    }


    public function __construct()
    {
        $this->middleware('permission:view_transaction', ['only' => ['index', 'show']]);
        $this->middleware('permission:update_transaction', ['only' => ['update', 'destroy' . 'bulk_update']]);
    }


    public function index(): Response|\Illuminate\Http\JsonResponse
    {
        $plan_size = Cache::remember(
            'admin_transaction_plan_sizes',
            86400,
            fn() =>
            DataPlan::select('size', 'volume')->distinct()
                ->whereNotNull('size')->whereNotNull('volume')->get()
                ->map(fn($plan) => ['value' => $plan->size . strtoupper($plan->volume), 'label' => $plan->size . strtoupper($plan->volume)])
                ->unique('value')->values()
                ->prepend(['value' => '', 'label' => 'All Sizes'])
        );

        $plan_type = Cache::remember(
            'admin_transaction_plan_types',
            86400,
            fn() =>
            DataPlanType::select('name')->distinct()->whereNotNull('name')->where('active', 1)->get()
                ->map(fn($t) => ['value' => $t->name, 'label' => ucfirst(strtolower($t->name))])
                ->prepend(['value' => '', 'label' => 'All Plan Types'])
        );

        $networks = Cache::remember(
            'admin_transaction_networks',
            86400,
            fn() =>
            MobileNetwork::select('name')->distinct()->whereNotNull('name')->where('data_active', 1)->get()
                ->map(fn($n) => ['value' => strtolower($n->name), 'label' => strtoupper($n->name)])
                ->prepend(['value' => '', 'label' => 'All Networks'])
        );

        if (!request('fetch_data')) {
            return Inertia::render('Admin/Transactions/Index', [
                'transactions' => ['data' => [], 'meta' => ['total' => 0]],
                'total_amount' => '0.00',
                'plan_size' => $plan_size,
                'plan_type' => $plan_type,
                'networks' => $networks,
            ]);
        }

        $isTopify = $this->isTopify();
        $pageSize = $isTopify ? request('page_size', 20) : request('pageSize', 20);
        $currentPage = request('page', 1);
        $from = request('from');
        $to = request('to');
        $type = request('transaction_type');

        $data = Transaction::whereNot('transactionable_type', 'App\\Models\\BonusWalletTransaction')
            ->with(['user' => fn($q) => $q->withTrashed()]);

        if ($from && $to) {
            $data->whereBetween('created_at', [$from . ' 00:00:00', $to . ' 23:59:59']);
        } elseif ($isTopify) {
            $data->where('created_at', '>=', now()->subDays(7));
        }

        if (!$isTopify) {
            $data->with(['transactionable' => function ($morphTo) {
                $morphTo->morphWith([
                    'App\Models\DataTransaction' => ['network', 'plan', 'plan.planType'],
                    'App\Models\AirtimeTransaction' => ['network'],
                ]);
            }]);
        }

        // When filtering by transaction_channel (e.g. Transfer/payout), skip the
        // transactionable_type constraint so all payout transactions are returned.
        if (!request('transaction_channel')) {
            if ($type) {
                $data->where('transactionable_type', 'App\\Models\\' . $type);
            } else {
                $data->whereNotIn('transactionable_type', [
                    'App\\Models\\BonusWalletTransaction',
                    'App\\Models\\ResultCheckerTransaction',
                    'App\\Models\\CableSubscriptionTransaction',
                ]);
            }
        }

        // ─── Filters ──────────────────────────────────────────────────────
        if (request('network')) {
            $data->whereHasMorph(
                'transactionable',
                ['App\\Models\\DataTransaction', 'App\\Models\\AirtimeTransaction'],
                fn($q) => $q->whereHas('network', fn($nq) => $nq->where('name', 'like', '%' . request('network') . '%'))
            );
        }

        if (request('plan_size')) {
            $planSizeInput = trim(strtolower(request('plan_size')));
            $data->whereHasMorph('transactionable', ['App\\Models\\DataTransaction'], function ($q) use ($planSizeInput) {
                $q->whereHas('plan', function ($pq) use ($planSizeInput) {
                    if (preg_match('/^([0-9.]+)\s*(gb|mb)$/i', $planSizeInput, $m)) {
                        $pq->where('size', (float) $m[1])->where('volume', strtolower($m[2]));
                    } elseif (is_numeric($planSizeInput)) {
                        $pq->where('size', (float) $planSizeInput);
                    } else {
                        $pq->where('size', 'like', '%' . $planSizeInput . '%');
                    }
                });
            });
        }

        if (request('plan_type')) {
            $data->whereHasMorph(
                'transactionable',
                ['App\\Models\\DataTransaction'],
                fn($q) => $q->whereHas('plan.planType', fn($pq) => $pq->where('name', 'like', '%' . request('plan_type') . '%'))
            );
        }

        if (request('affected_number')) {
            $data->whereHasMorph(
                'transactionable',
                ['App\\Models\\DataTransaction', 'App\\Models\\AirtimeTransaction'],
                fn($q) => $q->where('phone_number', 'like', '%' . request('affected_number') . '%')
            );
        }

        if (request('transaction_id')) {
            $search = request('transaction_id');
            $data->where(function ($q) use ($search) {
                $q->where('reference', 'like', '%' . $search . '%')
                    ->orWhere('api_reference', 'like', '%' . $search . '%');
            });
        }

        if (request('amount_min')) {
            $data->where('amount', '>=', request('amount_min'));
        }
        if (request('amount_max')) {
            $data->where('amount', '<=', request('amount_max'));
        }

        if (request('account_number')) {
            $accountNumber = request('account_number');
            $data->whereHas('user', fn($uq) => $uq->where(
                fn($q) =>
                $q->where('bank_account_number', 'like', '%' . $accountNumber . '%')
                    ->orWhereHas('bankAccounts', fn($bq) => $bq->where('account_number', 'like', '%' . $accountNumber . '%'))
            ));
        }

        if (request('request_source')) {
            $data->where('request_source', request('request_source'));
        }

        // ─── Transfer / Channel Filter ───────────────────────────────────────
        // When filtering by transaction_channel (e.g. "payout" = bank transfer),
        // we bypass the transactionable_type restriction so all payout transactions
        // are returned regardless of their type.
        if (request('transaction_channel')) {
            $data->where('transaction_channel', request('transaction_channel'));
        }

        $data->filter(FilterRequest::only(['search', 'trashed', 'user_id', 'status']));

        if ($isTopify) {
            $totalAmount = Cache::remember(
                'admin_tx_total_' . md5(request()->fullUrl()),
                120,
                fn() => (clone $data)->sum('amount')
            );

            $paginatedData = $data->latest()->paginate($pageSize, ['*'], 'page', $currentPage);

            $paginatedData->loadMorph('transactionable', [
                'App\\Models\\DataTransaction' => ['network', 'plan', 'plan.planType'],
                'App\\Models\\AirtimeTransaction' => ['network'],
            ]);
        } else {
            $totalAmount = $data->sum('amount');
            $paginatedData = $data->latest()->paginate($pageSize, ['*'], 'page', $currentPage);
        }

        return response()->json([
            'transactions' => AdminTransactionResource::collection($paginatedData)->response()->getData(true),
            'total_amount' => number_format($totalAmount, 2),
        ]);
    }

    public function show(Transaction $transaction)
    {
        return new AdminTransactionResource($transaction);
    }


    public function update(Request $request, Transaction $transaction)
    {
        $request->validate([
            'status' => 'required|in:failed,success,refunded'
        ]);

        if ($request->status === 'refunded') { // validate transactiontype in: Airtime, Data,
            // Prevent refunding a transaction more than 2 times
            $refundCount = $this->countRefundsForTransaction($transaction);
            if ($refundCount >= 2) {
                return back()->withErrors([
                    'refund_error' => 'This transaction has already been refunded ' . $refundCount . ' time(s). Maximum of 2 refunds allowed.'
                ]);
            }

            $user = $transaction->user;
            $wallet = $user->wallet;

            // Check if this is a payout transaction (bank transfer) that needs 9PSB refund
            $isPayoutTransaction = $transaction->transaction_channel === 'payout';
            $ninePsbRefundResult = null;

            $balance_before = $wallet->total_balance;
            if ($isPayoutTransaction && $this->isTopify()) {
                // Attempt to refund via 9PSB first
                $ninePsbRefundResult = $this->process9PsbRefund($user, $transaction);

                if (isset($ninePsbRefundResult['error'])) {
                    Log::error('9PSB refund failed for payout transaction', [
                        'transaction_id' => $transaction->id,
                        'user_id' => $user->id,
                        'error' => $ninePsbRefundResult['error']
                    ]);

                    // Return error to admin - don't proceed with local refund if 9PSB fails
                    return back()->withErrors([
                        'refund_error' => '9PSB refund failed: ' . $ninePsbRefundResult['error']
                    ]);
                }
            } else {
                $wallet->increment('balance', $transaction->amount);
            }

            $balance_after = $wallet->total_balance;

            $newTransaction = $transaction->transactionable_type::create([
                ...collect($transaction->transactionable)
            ]);

            // Prepare transaction data excluding unique fields
            $transactionData = collect($transaction->toArray())
                ->except(['id', 'created_at', 'updated_at', 'api_reference']) // Exclude unique fields
                ->merge([
                    'status' => 'refunded',
                    'reference' => $this->generateRef(),
                    'api_reference' => $this->generateApiReference(), // Generate new api_reference
                    'balance_before' => $balance_before,
                    'balance_after' => $balance_after,
                    'api_response' => 'Refund for TX#' . $transaction->id . ' (' . $transaction->reference . ')',
                ])
                ->toArray();

            // Store General Transaction
            $newTransaction->transaction()->create($transactionData);


            $transaction->update([
                'status' => 'failed'
            ]);

            // Enhanced webhook notification with more details
            webhook_send_transaction_update(
                $user->id,
                $transaction,
                'refunded',
                [
                    'refund_amount' => $transaction->amount,
                    'refund_reason' => 'Admin initiated refund',
                    'processed_by' => auth()->user()->email ?? 'system',
                    'processed_at' => now()->toIso8601String()
                ]
            );


        } else {
            $transaction->update([
                'status' => $request->status
            ]);

            // Enhanced webhook notification with detailed transaction info
            webhook_send_transaction_update(
                $transaction->user->id,
                $transaction, // Pass the entire transaction object
                $request->status,
                [
                    'previous_status' => $transaction->getOriginal('status'),
                    'updated_by' => auth()->user()->email ?? 'system',
                    'updated_at' => now()->toIso8601String(),
                    'admin_action' => true
                ]
            );

        }

        return back();
    }

    private function generateRef()
    {
        $number = 'TX' . now()->month . now()->year . mt_rand(100000, 999999);
        if (Transaction::where('reference', $number)->exists()) {
            return $this->generateRef();
        }
        return $number;
    }

    private function generateApiReference()
    {
        $apiRef = now()->format('Ymd') . now()->format('Hi') . substr(uniqid(), 2, 12);
        if (Transaction::where('api_reference', $apiRef)->exists()) {
            return $this->generateApiReference();
        }
        return $apiRef;
    }

    /**
     * Process 9PSB refund for payout transactions
     * Credits the user's 9PSB wallet with the refund amount
     * 
     * @param \App\Models\User $user
     * @param Transaction $transaction
     * @return array
     */
    private function process9PsbRefund($user, Transaction $transaction): array
    {
        try {
            // Get user's 9PSB funding account
            $funding = $user->fundingAccounts()->where('bank_code', '9000')->first();

            if (!$funding) {
                Log::warning('User does not have 9PSB account for refund', [
                    'user_id' => $user->id,
                    'transaction_id' => $transaction->id
                ]);

                // If user doesn't have 9PSB account, we can still do local refund
                // Return success but note that no 9PSB credit was made
                return [
                    'status' => 'skipped',
                    'message' => 'User does not have a 9PSB wallet. Local wallet refund only.'
                ];
            }

            $accountNumber = $funding->account_number;
            $amount = (float) $transaction->amount;
            $narration = 'Refund: ' . substr($transaction->reference, 0, 15);

            // Master account to send refund from
            $masterAccount = config('settings.ninepsb_master_account');
            $masterAccountName = 'Topify Master';
            $bankCode = '120001';
            $reference = 'BXF' . date('ymdHis') . rand(10, 99);

            Log::info('Initiating 9PSB refund credit', [
                'user_id' => $user->id,
                'account_number' => $accountNumber,
                'amount' => $amount,
                'transaction_id' => $transaction->id,
                'original_reference' => $transaction->reference
            ]);

            // Credit the user's 9PSB wallet by transferring from master account
            $creditResult = WalletHelper::transferToBank(
                $masterAccount,       // fromAccount (master)
                $accountNumber,       // toAccount (user's 9PSB)
                $bankCode,
                $user->name ?? 'User',
                $amount,
                substr($narration, 0, 25),
                $reference
            );

            // Check if credit was successful
            if (isset($creditResult['error'])) {
                Log::error('9PSB credit failed during refund', [
                    'user_id' => $user->id,
                    'transaction_id' => $transaction->id,
                    'error' => $creditResult['error']
                ]);

                return [
                    'error' => $creditResult['error']
                ];
            }

            $isSuccess = WalletHelper::isNinePsbPaymentSuccessful($creditResult);

            if (!$isSuccess) {
                $errorMessage = WalletHelper::extractNinePsbErrorMessage($creditResult);
                Log::error('9PSB credit unsuccessful during refund', [
                    'user_id' => $user->id,
                    'transaction_id' => $transaction->id,
                    'response' => $creditResult
                ]);

                return [
                    'error' => $errorMessage
                ];
            }

            Log::info('9PSB refund credit successful', [
                'user_id' => $user->id,
                'transaction_id' => $transaction->id,
                'amount' => $amount,
                'account_number' => $accountNumber,
                'credit_response' => $creditResult
            ]);

            // Also credit the user's main_balance (local 9PSB balance)
            $wallet = $user->wallet;
            if ($wallet) {
                $wallet->increment('main_balance', $amount);
                Log::info('main_balance credited for 9PSB refund', [
                    'user_id' => $user->id,
                    'amount' => $amount,
                    'new_main_balance' => $wallet->main_balance
                ]);
            }

            return [
                'status' => 'success',
                'message' => '9PSB wallet credited successfully',
                'amount' => $amount,
                'account_number' => $accountNumber,
                'api_response' => $creditResult
            ];

        } catch (\Exception $e) {
            Log::error('Exception during 9PSB refund', [
                'user_id' => $user->id,
                'transaction_id' => $transaction->id,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);

            return [
                'error' => 'Refund processing error: ' . $e->getMessage()
            ];
        }
    }

    /**
     * Count how many times a transaction has already been refunded.
     * Checks for refund records linked by the original transaction ID in api_response,
     * and also catches older refunds that used the generic 'Transaction Refunded' message.
     */
    private function countRefundsForTransaction(Transaction $transaction): int
    {
        // Count refunds that explicitly reference this transaction's ID (new format)
        $count = Transaction::where('status', 'refunded')
            ->where('api_response', 'like', 'Refund for TX#' . $transaction->id . ' %')
            ->count();

        if ($count > 0) {
            return $count;
        }

        // Fallback for older refunds: match by user_id + amount + generic api_response
        // that were created after the original transaction
        $count = Transaction::where('status', 'refunded')
            ->where('user_id', $transaction->user_id)
            ->where('amount', $transaction->amount)
            ->where('transactionable_type', $transaction->transactionable_type)
            ->where('created_at', '>', $transaction->created_at)
            ->where(function ($q) {
                $q->where('api_response', 'like', '%Transaction Refunded%')
                  ->orWhere('api_response', 'like', 'Refund for TX#%');
            })
            ->count();

        return $count;
    }

    public function bulkUpdate(Request $request)
    {
        $request->validate([
            'ids' => 'required|array',
            'ids.*' => 'required|exists:transactions,id',
            'status' => 'required|in:failed,success,refunded',
        ]);

        $successful = [];
        $failed = [];

        DB::beginTransaction();

        try {
            foreach ($request->ids as $id) {
                try {
                    $transaction = Transaction::findOrFail($id);

                    if ($transaction->status !== 'refunded' && $transaction->transactionable_type != 'WalletTransaction') {
                        if ($request->status === 'refunded') {
                            // Prevent refunding a transaction more than 2 times
                            $refundCount = $this->countRefundsForTransaction($transaction);
                            if ($refundCount >= 2) {
                                $failed[] = [
                                    'id' => $id,
                                    'message' => 'Transaction already refunded ' . $refundCount . ' time(s). Max 2 allowed.',
                                ];
                                continue;
                            }

                            $user = $transaction->user;
                            $wallet = $user->wallet;

                            // Check if this is a payout transaction that needs 9PSB refund
                            $isPayoutTransaction = $transaction->transaction_channel === 'payout';
                            $ninePsbRefundResult = null;

                            $balance_before = $wallet->total_balance;

                            if ($isPayoutTransaction && $this->isTopify()) {
                                // Attempt to refund via 9PSB
                                $ninePsbRefundResult = $this->process9PsbRefund($user, $transaction);

                                if (isset($ninePsbRefundResult['error'])) {
                                    $failed[] = [
                                        'id' => $id,
                                        'message' => '9PSB refund failed: ' . $ninePsbRefundResult['error'],
                                    ];
                                    continue; // Skip this transaction, move to next
                                }
                            } else {
                                $wallet->increment('balance', $transaction->amount);
                            }
                            $balance_after = $wallet->total_balance;

                            $newTransaction = $transaction->transactionable_type::create([
                                ...collect($transaction->transactionable)
                            ]);

                            // Prepare transaction data excluding unique fields
                            $transactionData = collect($transaction->toArray())
                                ->except(['id', 'created_at', 'updated_at', 'api_reference']) // Exclude unique fields
                                ->merge([
                                    'status' => 'refunded',
                                    'reference' => $this->generateRef(),
                                    'api_reference' => $this->generateApiReference(), // Generate new api_reference
                                    'balance_before' => $balance_before,
                                    'balance_after' => $balance_after,
                                    'api_response' => 'Refund for TX#' . $transaction->id . ' (' . $transaction->reference . ')',
                                ])
                                ->toArray();

                            // Store General Transaction
                            $newTransaction->transaction()->create($transactionData);

                            $transaction->update([
                                'status' => 'failed',
                            ]);

                            try {
                                webhook_send_transaction_update(
                                    $user->id,
                                    $transaction,
                                    'refunded',
                                    [
                                        'refund_amount' => $transaction->amount,
                                        'refund_reason' => 'Admin initiated refund',
                                        'processed_by' => auth()->user()->email ?? 'system',
                                        'processed_at' => now()->toIso8601String()
                                    ]
                                );
                            } catch (\Exception $e) {
                                // Log error but don't fail the transaction update
                                Log::error('Webhook failed for transaction: ' . $transaction->id, [
                                    'error' => $e->getMessage()
                                ]);
                            }

                        } else {
                            $transaction->status = $request->status;
                            $transaction->save();

                            try {
                                webhook_send_transaction_update(
                                    $transaction->user->id,
                                    $transaction,
                                    $request->status,
                                    [
                                        'previous_status' => $transaction->getOriginal('status'),
                                        'updated_by' => auth()->user()->email ?? 'system',
                                        'updated_at' => now()->toIso8601String(),
                                        'admin_action' => true,
                                        'bulk_update' => true
                                    ]
                                );
                            } catch (\Exception $e) {
                                // Log error but don't fail the transaction update
                                Log::error('Webhook failed for transaction: ' . $transaction->id, [
                                    'error' => $e->getMessage()
                                ]);
                            }
                        }

                        // Send webhook notification for each updated transaction
                        // webhook_send_transaction_update(
                        //     $transaction->user_id,
                        //     $transaction->id,
                        //     $request->status === 'refunded' ? 'refunded' : $request->status,
                        //     [
                        //         'bulk_update' => true,
                        //         'updated_by' => auth()->user()->email ?? 'system',
                        //         'batch_id' => uniqid('bulk_'),
                        //         'updated_at' => now()
                        //     ]
                        // );

                        $successful[] = $id;
                    } else {
                        $failed[] = [
                            'id' => $id,
                            'message' => 'Transaction is already refunded or is a wallet transaction',
                        ];
                    }
                } catch (\Exception $e) {
                    $failed[] = [
                        'id' => $id,
                        'message' => $e->getMessage(),
                    ];
                }
            }

            DB::commit();

            Log::info('Bulk update processed', [
                'successful' => $successful,
                'failed' => $failed,
            ]);
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Failed to process bulk update', [
                'error' => $e->getMessage(),
            ]);
        }

        return back();
    }

    /**
     * Preview how many transactions will be affected by archive/delete
     */
    public function archivePreview(Request $request)
    {
        $request->validate([
            'date_from' => 'required|date',
            'date_to' => 'required|date|after_or_equal:date_from',
        ]);

        $count = Transaction::where('created_at', '>=', $request->date_from . ' 00:00:00')
            ->where('created_at', '<=', $request->date_to . ' 23:59:59')
            ->count();

        $totalAmount = Transaction::where('created_at', '>=', $request->date_from . ' 00:00:00')
            ->where('created_at', '<=', $request->date_to . ' 23:59:59')
            ->sum('amount');

        return response()->json([
            'count' => $count,
            'total_amount' => number_format($totalAmount, 2),
            'date_from' => $request->date_from,
            'date_to' => $request->date_to,
        ]);
    }

    /**
     * Archive transactions (backup to archived_transactions then delete)
     */
    public function archiveTransactions(Request $request)
    {
        $request->validate([
            'date_from' => 'required|date',
            'date_to' => 'required|date|after_or_equal:date_from',
        ]);

        // Prevent archiving recent transactions (at least 1 month old)
        $dateTo = \Carbon\Carbon::parse($request->date_to);
        if ($dateTo->isAfter(now()->subMonth())) {
            return response()->json([
                'error' => 'Cannot archive transactions less than 1 month old for safety.'
            ], 422);
        }

        // Check for running archive/delete jobs
        $runningJob = TransactionArchiveJob::whereIn('status', ['pending', 'processing'])->first();
        if ($runningJob) {
            return response()->json([
                'error' => 'Another archive/delete job is already running. Please wait for it to complete.',
                'job_id' => $runningJob->id,
            ], 422);
        }

        // Create tracker
        $tracker = TransactionArchiveJob::create([
            'type' => 'archive',
            'status' => 'pending',
            'admin_id' => auth()->id(),
            'date_from' => $request->date_from,
            'date_to' => $request->date_to,
        ]);

        // Dispatch the job
        ArchiveTransactionsJob::dispatch($tracker->id);

        Log::info('Archive job dispatched', [
            'tracker_id' => $tracker->id,
            'admin_id' => auth()->id(),
            'date_from' => $request->date_from,
            'date_to' => $request->date_to,
        ]);

        return response()->json([
            'message' => 'Archive job has been queued successfully.',
            'job_id' => $tracker->id,
        ]);
    }

    /**
     * Permanently delete transactions (no backup)
     */
    public function deleteTransactions(Request $request)
    {
        $request->validate([
            'date_from' => 'required|date',
            'date_to' => 'required|date|after_or_equal:date_from',
        ]);

        // Prevent deleting recent transactions (at least 1 month old)
        $dateTo = \Carbon\Carbon::parse($request->date_to);
        if ($dateTo->isAfter(now()->subMonth())) {
            return response()->json([
                'error' => 'Cannot delete transactions less than 1 month old for safety.'
            ], 422);
        }

        // Check for running jobs
        $runningJob = TransactionArchiveJob::whereIn('status', ['pending', 'processing'])->first();
        if ($runningJob) {
            return response()->json([
                'error' => 'Another archive/delete job is already running. Please wait for it to complete.',
                'job_id' => $runningJob->id,
            ], 422);
        }

        $tracker = TransactionArchiveJob::create([
            'type' => 'delete',
            'status' => 'pending',
            'admin_id' => auth()->id(),
            'date_from' => $request->date_from,
            'date_to' => $request->date_to,
        ]);

        DeleteTransactionsJob::dispatch($tracker->id);

        Log::info('Delete job dispatched', [
            'tracker_id' => $tracker->id,
            'admin_id' => auth()->id(),
            'date_from' => $request->date_from,
            'date_to' => $request->date_to,
        ]);

        return response()->json([
            'message' => 'Delete job has been queued successfully.',
            'job_id' => $tracker->id,
        ]);
    }

    /**
     * List recent archive/delete jobs
     */
    public function archiveJobs()
    {
        $jobs = TransactionArchiveJob::with('admin:id,name,email')
            ->latest()
            ->limit(20)
            ->get()
            ->map(function ($job) {
                return [
                    'id' => $job->id,
                    'type' => $job->type,
                    'status' => $job->status,
                    'admin_name' => $job->admin->name ?? 'Unknown',
                    'date_from' => $job->date_from->format('Y-m-d'),
                    'date_to' => $job->date_to->format('Y-m-d'),
                    'total_count' => $job->total_count,
                    'processed_count' => $job->processed_count,
                    'failed_count' => $job->failed_count,
                    'progress' => $job->total_count > 0
                        ? round(($job->processed_count / $job->total_count) * 100, 1)
                        : 0,
                    'error_message' => $job->error_message,
                    'started_at' => $job->started_at?->diffForHumans(),
                    'completed_at' => $job->completed_at?->diffForHumans(),
                    'created_at' => $job->created_at->diffForHumans(),
                ];
            });

        return response()->json(['jobs' => $jobs]);
    }

    /**
     * Get status of a specific archive/delete job
     */
    public function archiveJobStatus($id)
    {
        $job = TransactionArchiveJob::findOrFail($id);

        return response()->json([
            'id' => $job->id,
            'type' => $job->type,
            'status' => $job->status,
            'total_count' => $job->total_count,
            'processed_count' => $job->processed_count,
            'failed_count' => $job->failed_count,
            'progress' => $job->total_count > 0
                ? round(($job->processed_count / $job->total_count) * 100, 1)
                : 0,
            'error_message' => $job->error_message,
            'started_at' => $job->started_at?->toIso8601String(),
            'completed_at' => $job->completed_at?->toIso8601String(),
        ]);
    }

    /**
     * Cancel a running archive/delete job
     */
    public function cancelArchiveJob($id)
    {
        $job = TransactionArchiveJob::findOrFail($id);

        if (!$job->isRunning()) {
            return response()->json([
                'error' => 'This job is not currently running.'
            ], 422);
        }

        $job->update(['status' => 'cancelled']);

        Log::info('Archive job cancelled by admin', [
            'tracker_id' => $job->id,
            'admin_id' => auth()->id(),
        ]);

        return response()->json([
            'message' => 'Job has been cancelled. It will stop after the current chunk completes.'
        ]);
    }
}



