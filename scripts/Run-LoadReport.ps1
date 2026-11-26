param(
    [Parameter(Mandatory = $true)]
    [string]$BaseUrl,
    [string]$Label = 'baseline'
)

$ErrorActionPreference = 'Stop'
$projectRoot = Split-Path -Parent $PSScriptRoot
Set-Location $projectRoot

if (-not (Get-Command k6 -ErrorAction SilentlyContinue)) {
    throw 'k6 is not installed or is not on PATH. Install it, then rerun this command.'
}

$safeLabel = $Label -replace '[^a-zA-Z0-9_-]', '-'
$stamp = Get-Date -Format 'yyyyMMdd-HHmmss'
$reportDirectory = Join-Path $projectRoot 'reports'
New-Item -ItemType Directory -Path $reportDirectory -Force | Out-Null
$summaryPath = Join-Path $reportDirectory "$stamp-$safeLabel-summary.json"
$rawPath = Join-Path $reportDirectory "$stamp-$safeLabel-timeseries.json"
$markdownPath = Join-Path $reportDirectory "$stamp-$safeLabel-report.md"

$env:BASE_URL = $BaseUrl.TrimEnd('/')
$startedAt = Get-Date
& k6 run --summary-export $summaryPath --out "json=$rawPath" load/production-scenarios.js
$exitCode = $LASTEXITCODE
$finishedAt = Get-Date

if (-not (Test-Path $summaryPath)) {
    throw "k6 did not produce a summary at $summaryPath. Exit code: $exitCode"
}

$summary = Get-Content -Raw $summaryPath | ConvertFrom-Json
function Get-MetricValue([string]$Name, [string]$Statistic) {
    $metric = $summary.metrics.PSObject.Properties[$Name].Value
    if ($null -eq $metric) { return 'n/a' }
    $value = $metric.values.PSObject.Properties[$Statistic].Value
    if ($null -eq $value) { return 'n/a' }
    return [math]::Round([double]$value, 2)
}

$httpFailurePercent = (Get-MetricValue 'http_req_failed' 'rate')
if ($httpFailurePercent -ne 'n/a') { $httpFailurePercent = [math]::Round($httpFailurePercent * 100, 2) }
$checksPasses = Get-MetricValue 'checks' 'passes'
$checksFails = Get-MetricValue 'checks' 'fails'

$report = @"
# Load-test report: $safeLabel

## Run identity

| Field | Value |
| --- | --- |
| Target | $env:BASE_URL |
| Started | $startedAt |
| Finished | $finishedAt |
| k6 exit code | $exitCode |
| Raw time-series | ``$(Split-Path -Leaf $rawPath)`` |

## Overall user experience

| Metric | Result |
| --- | ---: |
| HTTP requests | $(Get-MetricValue 'http_reqs' 'count') |
| Request rate / sec | $(Get-MetricValue 'http_reqs' 'rate') |
| Failed HTTP requests | $httpFailurePercent% |
| Check passes / fails | $checksPasses / $checksFails |
| Request duration avg | $(Get-MetricValue 'http_req_duration' 'avg') ms |
| Request duration p90 | $(Get-MetricValue 'http_req_duration' 'p(90)') ms |
| Request duration p95 | $(Get-MetricValue 'http_req_duration' 'p(95)') ms |
| Request duration p99 | $(Get-MetricValue 'http_req_duration' 'p(99)') ms |
| Waiting / server time p95 | $(Get-MetricValue 'http_req_waiting' 'p(95)') ms |
| Connection time p95 | $(Get-MetricValue 'http_req_connecting' 'p(95)') ms |

## Business-path latency

| Path | Average ms | p95 ms | Success rate |
| --- | ---: | ---: | ---: |
| Catalog read | $(Get-MetricValue 'lab_catalog_duration' 'avg') | $(Get-MetricValue 'lab_catalog_duration' 'p(95)') | HTTP check |
| Checkout / stock reservation | $(Get-MetricValue 'lab_checkout_duration' 'avg') | $(Get-MetricValue 'lab_checkout_duration' 'p(95)') | $(Get-MetricValue 'lab_checkout_success' 'rate') |
| Payment webhook | $(Get-MetricValue 'lab_webhook_duration' 'avg') | $(Get-MetricValue 'lab_webhook_duration' 'p(95)') | $(Get-MetricValue 'lab_webhook_success' 'rate') |
| CRM import | $(Get-MetricValue 'lab_crm_duration' 'avg') | $(Get-MetricValue 'lab_crm_duration' 'p(95)') | HTTP check |
| ERP journal | $(Get-MetricValue 'lab_erp_duration' 'avg') | $(Get-MetricValue 'lab_erp_duration' 'p(95)') | HTTP check |
| Unexpected responses | $(Get-MetricValue 'lab_unexpected_responses' 'count') | - | - |

## Interpretation

- **Pass candidate:** failed requests < 2%, overall p95 < 1,500 ms, no unexpected responses, and all business-path checks pass.
- **Server bottleneck likely:** `http_req_waiting` rises with p95 while connection time stays low. Check Hostinger PHP workers, CPU, RAM, database queries, and cache hit rate.
- **Network/client bottleneck likely:** connection or TLS time rises while waiting time remains stable.
- **Correctness failure:** checkout or webhook success drops, or unexpected responses rise. Inspect Laravel logs and the `orders`, `payment_webhooks`, `outbox_messages`, and `journal_entries` tables.

This report measures user-visible HTTP behavior. Compare its timestamps with Hostinger hPanel CPU, RAM, I/O, entry-process/PHP-worker, and MySQL charts to identify the limiting resource.
"@

Set-Content -Path $markdownPath -Value $report -Encoding utf8
Write-Host "Report: $markdownPath"
Write-Host "Summary: $summaryPath"
Write-Host "Time series: $rawPath"
exit $exitCode
