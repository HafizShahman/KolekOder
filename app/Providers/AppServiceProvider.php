<?php

namespace App\Providers;

use App\Domain\Audit\Audit;
use App\Domain\Audit\AuditObserver;
use App\Domain\Payments\BillplzGateway;
use App\Domain\Payments\PaymentGateway;
use App\Models\Product;
use App\Models\Promo;
use App\Models\ShopStaff;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(PaymentGateway::class, BillplzGateway::class);
        $this->app->scoped(Audit::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Product::observe(AuditObserver::class);
        Promo::observe(AuditObserver::class);
        ShopStaff::observe(AuditObserver::class);
    }
}
