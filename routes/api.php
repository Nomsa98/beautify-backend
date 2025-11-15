<?php


use Illuminate\Support\Facades\Route;
use App\Http\Controllers\UserController;
use App\Http\Controllers\SearchController;
use App\Http\Controllers\ServiceController;
use App\Http\Controllers\ReportsController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\InventoryController;
use App\Http\Controllers\AppointmentController;
use App\Http\Controllers\GuestBookingController;
use App\Http\Controllers\UserFavoriteController;
use App\Http\Controllers\PaymentMethodController;
use App\Http\Controllers\UserManagementController;
use App\Http\Controllers\ChatbotController;
use App\Http\Controllers\CustomerWalletController;
use App\Http\Controllers\ReviewController;
use App\Http\Controllers\CustomerBookingController;
use App\Http\Controllers\PaymentController;
use App\Http\Controllers\BookingPaymentController;

// Guest routes (no authentication required)
Route::get('/guest/services', [GuestBookingController::class, 'getServices']);
Route::post('/guest/booking', [GuestBookingController::class, 'store']);
Route::get('/guest/available-slots', [GuestBookingController::class, 'getAvailableSlots']);
Route::get('/guest/booking/{reference}', [GuestBookingController::class, 'getBookingByReference']);
Route::get('/guest/payment-callback', [GuestBookingController::class, 'handlePaymentCallback']);

// Public service routes (no authentication required)
Route::get('/public/services', [ServiceController::class, 'publicServices']);
Route::get('/services/categories', [ServiceController::class, 'getCategories']);
Route::get('/public/payment-methods', [PaymentMethodController::class, 'publicIndex']);
Route::get('/public/available-staff', [AppointmentController::class, 'getAvailableStaffForBooking']);
Route::get('/public/available-slots', [AppointmentController::class, 'getAvailableSlots']);
Route::get('/public/services/{service}/reviews', [ReviewController::class, 'getServiceReviews']);
Route::get('/public/staff/{staff}/reviews', [ReviewController::class, 'getStaffReviews']);

// Search routes (public access)
Route::get('/search/services', [SearchController::class, 'searchServices']);
Route::get('/search/suggestions', [SearchController::class, 'searchSuggestions']);
Route::get('/search/popular', [SearchController::class, 'getPopularSearches']);
Route::get('/search/global', [SearchController::class, 'globalSearch']);

Route::middleware(['auth:sanctum', 'check.license'])->group(function () {
    Route::get('/user', [UserController::class, 'index']);

    // Additional search routes for authenticated users
    Route::get('/search/appointments', [SearchController::class, 'searchAppointments']);
    Route::get('/search/clients', [SearchController::class, 'searchClients']);

    // Customer booking routes (for authenticated customers)
    Route::prefix('customer')->group(function () {
        Route::post('/booking', [AppointmentController::class, 'customerBooking']);
        Route::get('/bookings', [AppointmentController::class, 'customerBookings']);
        Route::get('/booking/{appointment}', [AppointmentController::class, 'customerBookingDetails']);
        Route::patch('/booking/{appointment}/cancel', [AppointmentController::class, 'customerCancelBooking']);
        Route::patch('/booking/{appointment}/reschedule', [AppointmentController::class, 'rescheduleAppointment']);
        Route::patch('/booking/{appointment}/modify', [AppointmentController::class, 'modifyAppointment']);
        Route::get('/available-slots', [AppointmentController::class, 'getAvailableSlots']);
        Route::get('/available-staff', [AppointmentController::class, 'getAvailableStaffForBooking']);
        Route::get('/cancellation-policy', [AppointmentController::class, 'getCancellationPolicy']);

        // Wallet routes
        Route::get('/wallet', [CustomerWalletController::class, 'index']);
        Route::post('/wallet/add-funds', [CustomerWalletController::class, 'addFunds']);
        Route::get('/wallet/transactions', [CustomerWalletController::class, 'transactions']);

        // Appointment history
        Route::get('/appointments/history', [AppointmentController::class, 'customerHistory']);

        // Reviews
        Route::post('/reviews', [ReviewController::class, 'store']);
        Route::get('/reviews/can-review/{appointment}', [ReviewController::class, 'canReview']);
    });

    // New booking and payment routes (RECOMMENDED - Pay first, book after)
    Route::post('/booking/initialize-payment', [BookingPaymentController::class, 'initializeBookingPayment']);
    Route::post('/booking/payment-callback', [BookingPaymentController::class, 'handleCallback']);
    
    // Legacy routes (for backward compatibility)
    Route::post('/appointments', [CustomerBookingController::class, 'store']);
    Route::get('/rewards/available', [CustomerBookingController::class, 'getAvailableRewards']);
    
    // Payment routes
    Route::get('/payment-methods', [PaymentController::class, 'getPaymentMethods']);
    Route::get('/payment/public-key', [PaymentController::class, 'getPublicKey']);
    
    // Staff: Mark cash payment as completed
    Route::post('/payment/cash/{appointmentId}/mark-paid', [PaymentController::class, 'markCashPaymentCompleted']);

    // User favorites routes
    Route::prefix('favorites')->group(function () {
        Route::get('/', [UserFavoriteController::class, 'index']);
        Route::post('/', [UserFavoriteController::class, 'store']);
        Route::delete('/{serviceId}', [UserFavoriteController::class, 'destroy']);
        Route::post('/toggle', [UserFavoriteController::class, 'toggle']);
        Route::post('/sync', [UserFavoriteController::class, 'sync']);
    });

    // Rewards and referrals routes
    Route::prefix('rewards')->group(function () {
        Route::get('/stats', [App\Http\Controllers\RewardsController::class, 'stats']);
        Route::get('/referral-code', [App\Http\Controllers\RewardsController::class, 'getReferralCode']);
        Route::get('/referrals', [App\Http\Controllers\RewardsController::class, 'getReferrals']);
        Route::get('/', [App\Http\Controllers\RewardsController::class, 'getRewards']);
        Route::post('/{reward}/use', [App\Http\Controllers\RewardsController::class, 'useReward']);
        Route::post('/track-referral', [App\Http\Controllers\RewardsController::class, 'trackReferral']);
    });

    // Service management routes (admin only)
    Route::apiResource('services', ServiceController::class);

    // Additional service routes if needed
    Route::post('/services/{service}/toggle-status', [ServiceController::class, 'toggleStatus']);
    Route::post('/services/{service}/duplicate', [ServiceController::class, 'duplicate']);

    // Dashboard stats route
    Route::get('/dashboard/stats', [DashboardController::class, 'getStats']);

    // Reports and analytics routes
    Route::prefix('reports')->group(function () {
        Route::get('/financial', [ReportsController::class, 'financialReports']);
        Route::get('/appointments', [ReportsController::class, 'appointmentAnalytics']);
        Route::get('/clients', [ReportsController::class, 'clientAnalytics']);
        Route::get('/staff', [ReportsController::class, 'staffPerformance']);
        Route::get('/export', [ReportsController::class, 'exportReports']);
    });

    // Inventory management routes
    Route::prefix('inventory')->group(function () {
        Route::get('/statistics', [InventoryController::class, 'statistics']);
        Route::get('/products', [InventoryController::class, 'products']);
        Route::post('/products', [InventoryController::class, 'storeProduct']);
        Route::put('/products/{product}', [InventoryController::class, 'updateProduct']);
        Route::delete('/products/{product}', [InventoryController::class, 'deleteProduct']);
        Route::post('/products/{product}/adjust-stock', [InventoryController::class, 'adjustStock']);
        Route::get('/stock-movements', [InventoryController::class, 'stockMovements']);
        Route::get('/suppliers', [InventoryController::class, 'suppliers']);
        Route::post('/suppliers', [InventoryController::class, 'storeSupplier']);
        Route::put('/suppliers/{supplier}', [InventoryController::class, 'updateSupplier']);
        Route::delete('/suppliers/{supplier}', [InventoryController::class, 'deleteSupplier']);
        Route::get('/categories', [InventoryController::class, 'categories']);
    });

        Route::get('/users', [UserManagementController::class, 'index']);
        Route::post('/users', [UserManagementController::class, 'store']);
    Route::get('/users/roles', [UserManagementController::class, 'getRoles']);
    Route::put('/users/{user}', [UserManagementController::class, 'update']);
    Route::delete('/users/{user}', [UserManagementController::class, 'destroy']);
    Route::patch('/users/{user}/reset-password', [UserManagementController::class, 'resetPassword']);

    Route::prefix('payment-methods')->group(function () {
        Route::get('/', [PaymentMethodController::class, 'index']);
        Route::post('/', [PaymentMethodController::class, 'store']);
        Route::get('/types', [PaymentMethodController::class, 'types']);
        Route::get('/{paymentMethod}', [PaymentMethodController::class, 'show']);
        Route::put('/{paymentMethod}', [PaymentMethodController::class, 'update']);
        Route::delete('/{paymentMethod}', [PaymentMethodController::class, 'destroy']);
        Route::patch('/{paymentMethod}/reactivate', [PaymentMethodController::class, 'reactivate']);
    });

    Route::prefix('appointments')->group(function () {
        Route::get('/', [AppointmentController::class, 'index']);
        Route::get('/statistics', [AppointmentController::class, 'statistics']);
        Route::get('/today-schedule', [AppointmentController::class, 'todaySchedule']);
        Route::patch('/{appointment}/notes', [AppointmentController::class, 'addNotes']);
        Route::patch('/{appointment}/status', [AppointmentController::class, 'updateStatus']);
        Route::get('/available-staff', [AppointmentController::class, 'getStaffForAssignment']);
        Route::patch('/{appointment}/assign-staff', [AppointmentController::class, 'assignStaff']);
    });


    Route::prefix('chatbot')->group(function () {
        Route::post('/chat', [ChatbotController::class, 'chat']);
        Route::get('/welcome', [ChatbotController::class, 'welcome']);
    });

    Route::prefix('reviews')->group(function () {
        Route::get('/', [ReviewController::class, 'index']);
        Route::delete('/{review}', [ReviewController::class, 'destroy']);
        Route::patch('/{review}/status', [ReviewController::class, 'updateStatus']);
        Route::patch('/{review}/toggle-featured', [ReviewController::class, 'toggleFeatured']);
    });

    // Client management routes
    Route::prefix('clients')->group(function () {
        Route::get('/', [App\Http\Controllers\ClientController::class, 'index']);
        Route::post('/', [App\Http\Controllers\ClientController::class, 'store']);
        Route::get('/{client}', [App\Http\Controllers\ClientController::class, 'show']);
        Route::put('/{client}', [App\Http\Controllers\ClientController::class, 'update']);
        Route::delete('/{client}', [App\Http\Controllers\ClientController::class, 'destroy']);
        Route::get('/{client}/appointments', [App\Http\Controllers\ClientController::class, 'appointments']);
        Route::get('/export/all', [App\Http\Controllers\ClientController::class, 'export']);
    });

    // Payment management routes
    Route::prefix('payments')->group(function () {
        Route::get('/', [App\Http\Controllers\PaymentManagementController::class, 'index']);
        Route::get('/export', [App\Http\Controllers\PaymentManagementController::class, 'export']);
        Route::get('/analytics', [App\Http\Controllers\PaymentManagementController::class, 'analytics']);
        Route::get('/{payment}', [App\Http\Controllers\PaymentManagementController::class, 'show']);
        Route::post('/{payment}/mark-paid', [App\Http\Controllers\PaymentManagementController::class, 'markAsPaid']);
        Route::post('/{payment}/refund', [App\Http\Controllers\PaymentManagementController::class, 'refund']);
    });

    // Tenant profile routes
    Route::get('/tenant/profile', [App\Http\Controllers\TenantProfileController::class, 'show']);
    Route::put('/tenant/profile', [App\Http\Controllers\TenantProfileController::class, 'update']);

    // Provider approval routes (Super Admin only)
    Route::prefix('providers')->group(function () {
        Route::get('/', [App\Http\Controllers\ProviderApprovalController::class, 'index']);
        Route::get('/{tenant}', [App\Http\Controllers\ProviderApprovalController::class, 'show']);
        Route::patch('/{tenant}/approve', [App\Http\Controllers\ProviderApprovalController::class, 'approve']);
        Route::patch('/{tenant}/reject', [App\Http\Controllers\ProviderApprovalController::class, 'reject']);
        Route::patch('/{tenant}/suspend', [App\Http\Controllers\ProviderApprovalController::class, 'suspend']);
        Route::patch('/{tenant}/reactivate', [App\Http\Controllers\ProviderApprovalController::class, 'reactivate']);
        Route::patch('/{tenant}/documents', [App\Http\Controllers\ProviderApprovalController::class, 'updateDocuments']);
    });
});
