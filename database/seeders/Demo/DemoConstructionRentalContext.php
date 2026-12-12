<?php

namespace Database\Seeders\Demo;

use App\Models\Branch;
use App\Models\CostCenter;
use App\Models\FinancialAccount;
use App\Models\Partner;
use App\Models\PaymentMethod;
use App\Models\PriceTable;
use App\Models\Product;
use App\Models\SlaPolicy;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Support\Collection;

class DemoConstructionRentalContext
{
    public Branch $mainBranch;

    /** @var Collection<int, Branch> */
    public Collection $branches;

    /** @var Collection<int, Warehouse> */
    public Collection $warehouses;

    /** @var Collection<int, Partner> */
    public Collection $clients;

    /** @var Collection<int, Partner> */
    public Collection $suppliers;

    /** @var Collection<int, Partner> */
    public Collection $carriers;

    /** @var Collection<int, Partner> */
    public Collection $employees;

    /** @var Collection<int, Partner> */
    public Collection $leads;

    /** @var Collection<int, Partner> */
    public Collection $representatives;

    /** @var Collection<int, Product> */
    public Collection $products;

    /** @var Collection<int, Product> */
    public Collection $services;

    public PriceTable $priceTable;

    public PriceTable $rentalPriceTable;

    public CostCenter $costCenter;

    public FinancialAccount $financialAccount;

    /** @var Collection<int, PaymentMethod> */
    public Collection $paymentMethods;

    public SlaPolicy $slaPolicy;

    public ?User $adminUser = null;

    public function __construct()
    {
        $this->branches = collect();
        $this->warehouses = collect();
        $this->clients = collect();
        $this->suppliers = collect();
        $this->carriers = collect();
        $this->employees = collect();
        $this->leads = collect();
        $this->representatives = collect();
        $this->products = collect();
        $this->services = collect();
        $this->paymentMethods = collect();
    }
}
