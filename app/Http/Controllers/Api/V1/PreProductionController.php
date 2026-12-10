<?php

namespace App\Http\Controllers\Api\V1;

/**
 * Pre-Production ("เตรียมงาน") for the mobile app: the same job cards as
 * Workflow but only orders still in status pre_production, with the work
 * type's preparation-stage steps — like ProductionController::index on the
 * website. Ticking a step uses the website's WorkflowController::toggleStep
 * (routes/api.php), which the website's Pre-Production page also calls.
 */
class PreProductionController extends WorkflowController
{
    protected bool $preProduction = true;
}
