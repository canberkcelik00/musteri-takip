<?php

namespace App\Mcp\Servers;

use App\Mcp\Tools\AssignService;
use App\Mcp\Tools\CompleteTask;
use App\Mcp\Tools\CreateCatalogService;
use App\Mcp\Tools\CreateTask;
use App\Mcp\Tools\CustomerCard;
use App\Mcp\Tools\CustomerUsage;
use App\Mcp\Tools\DeleteCatalogService;
use App\Mcp\Tools\DeleteCustomerService;
use App\Mcp\Tools\ListCalendar;
use App\Mcp\Tools\ListCatalog;
use App\Mcp\Tools\ListCharges;
use App\Mcp\Tools\ListPayments;
use App\Mcp\Tools\ListTasks;
use App\Mcp\Tools\RecordPayment;
use App\Mcp\Tools\SearchCustomers;
use App\Mcp\Tools\TodaySummary;
use App\Mcp\Tools\UpdateCharge;
use Laravel\Mcp\Server;
use Laravel\Mcp\Server\Attributes\Instructions;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Version;

/**
 * The Claude access endpoint (/mcp, U-42). Every tool calls an existing Action or model scope, checks the token
 * owner's permission and returns hand-picked fields; there is never a delete, cancel, archive or undo tool.
 */
#[Name('Müşteri Takip')]
#[Version('1.0.0')]
#[Instructions('Read the business data of a small web services company: customers, their services (and the stored hosting usage of their accounts), charges, payments, tasks and the calendar. All amounts are per currency and are never added across currencies. Dates are in the Europe/Istanbul timezone. With a read and write token some tools also add or finish a task, record a payment, add a catalog service, assign a service to a customer, edit an open charge, and delete a service that has no charge or is used nowhere (a deletion cannot be undone); nothing can be cancelled or archived here.')]
class MusteriTakipServer extends Server
{
    /**
     * Every tool in one tools/list page (the default 15 would cut the list).
     */
    public int $defaultPaginationLength = 50;

    protected array $tools = [
        TodaySummary::class,
        SearchCustomers::class,
        CustomerCard::class,
        CustomerUsage::class,
        ListCharges::class,
        ListPayments::class,
        ListTasks::class,
        ListCalendar::class,
        ListCatalog::class,
        CreateTask::class,
        CompleteTask::class,
        RecordPayment::class,
        CreateCatalogService::class,
        AssignService::class,
        UpdateCharge::class,
        DeleteCustomerService::class,
        DeleteCatalogService::class,
    ];

    protected array $resources = [
        //
    ];

    protected array $prompts = [
        //
    ];
}
