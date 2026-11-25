<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Exception;

/**
 * Repair status for the website tracker and the AUN Care app (server to server, API key).
 *
 * v2.0 (2026-11) -- everything the old response had is still there, unchanged; added:
 *   - the mobile search matches however the number was typed on the contact
 *     (017..., 88017..., +88017..., with spaces or dashes), not only an exact copy
 *   - all=1            -> "jobs": every job sheet of that customer (newest first), not only the last
 *   - customer_mobile  -> so the website can ask "last 4 digits of your number" before it shows
 *                         a customer's name, order number and photos (never sent on to a browser)
 *   - status_color / activities[].status -> the website colours and words any status from here
 *   - parts_used       -> the parts added on the job sheet ("Add parts"): name, quantity, unit
 *   - api_version      -> lets the website know these extras exist
 *   - an EMPTY key in .env no longer lets a request with no key through
 *   - the 50-entry activity limit now counts status changes only (other log lines used to eat it)
 */
class RepairStatusApiController extends Controller
{
    const API_VERSION = 2;

    public function check(Request $request)
    {
        // CORS origin (site that will call this API)
        $allowed_origin = 'https://aun-projector.com.bd';
        $cors = function ($response) use ($allowed_origin) {
            return $response
                ->header('Access-Control-Allow-Origin', $allowed_origin)
                ->header('Access-Control-Allow-Headers', 'Content-Type, X-API-KEY');
        };

        // 1) Security: API key. An unset key must never match an absent header.
        $api_key = trim((string) ($request->header('X-API-KEY') ?? $request->server('HTTP_X_API_KEY')));
        $env_key = trim((string) env('REPAIR_TRACK_API_KEY'));

        if ($env_key === '' || ! hash_equals($env_key, $api_key)) {
            return $cors(response()->json(['success' => false, 'message' => 'Unauthorized'], 401));
        }

        // 2) Input
        $search_by = (string) $request->get('search_by'); // job_sheet | invoice | mobile | serial
        $query     = trim((string) $request->get('query'));
        $serial    = trim((string) $request->get('serial')); // optional
        $want_all  = (string) $request->get('all') === '1';

        if (empty($search_by) || empty($query)) {
            return $cors(response()->json(['success' => false, 'message' => 'Search type and query are required'], 422));
        }

        try {
            // 3) Base query with correct joins (include rjs.id as job_sheet_id)
            $q = DB::table('repair_job_sheets as rjs')
                ->leftJoin('contacts as c', 'c.id', '=', 'rjs.contact_id')
                ->leftJoin('repair_statuses as rs', 'rs.id', '=', 'rjs.status_id')
                ->leftJoin('repair_device_models as rdm', 'rdm.id', '=', 'rjs.device_model_id');

            // Search condition
            if ($search_by === 'job_sheet') {
                $q->where('rjs.job_sheet_no', $query);
            } elseif ($search_by === 'mobile') {
                $this->whereMobile($q, $query);
            } elseif ($search_by === 'invoice') {
                // We assume invoice stored in custom_field_1 (if you store elsewhere change this)
                $q->where('rjs.custom_field_1', $query);
            } elseif ($search_by === 'serial') {
                // Direct serial lookup — the AUN app links its repair requests to
                // job sheets this way (serial is unique per physical unit and is
                // always typed into the job sheet).
                $q->where('rjs.serial_no', $query);
            } else {
                return $cors(response()->json(['success' => false, 'message' => 'Invalid search type'], 422));
            }

            // Optional serial validation
            if (!empty($serial)) {
                $q->where('rjs.serial_no', $serial);
            }

            $problem_col = $this->problemColumn();

            // Select fields (include custom fields for your new labels)
            $select = [
                'rjs.id as job_sheet_id',
                'rjs.job_sheet_no',
                'rjs.serial_no',
                'rjs.delivery_date',
                'rjs.estimated_cost',
                'rjs.created_at',
                'rjs.custom_field_1',
                'rjs.custom_field_2',
                'rjs.custom_field_3',
                'rjs.parts',
                'rs.name as status_name',
                'rs.color as status_color',
                // Businesses flag their own terminal statuses (e.g. "Delivered /
                // Collected") in Repair Settings — expose the flag so consumers
                // never hardcode status names.
                'rs.is_completed_status as status_is_completed',
                'c.name as customer_name',
                'c.mobile as customer_mobile',
                'rdm.name as device_model_name',
            ];
            if ($problem_col) {
                $select[] = "rjs.$problem_col as problem_reported";
            }

            // all=1: every job sheet that matches (a customer with two projectors in service,
            // a dealer, an earlier repair), newest first. "data" below stays the newest one.
            $jobs = [];
            if ($want_all) {
                $rows = (clone $q)->select($select)->orderBy('rjs.id', 'desc')->limit(30)->get();
                foreach ($rows as $r) {
                    $jobs[] = [
                        'job_sheet_no'     => $r->job_sheet_no ?? '',
                        'status'           => $r->status_name ?? '',
                        'status_color'     => $r->status_color ?? '',
                        'status_completed' => (bool) ($r->status_is_completed ?? false),
                        'device_model'     => $r->device_model_name ?? '',
                        'serial_number'    => $r->serial_no ?? '',
                        'created_at'       => $r->created_at ?? '',
                    ];
                }
            }

            $job = $q->select($select)
                ->orderBy('rjs.id', 'desc')
                ->first();

            if (!$job) {
                return $cors(response()->json(['success' => false, 'message' => 'No record found'], 404));
            }

            // Parse the "Problem reported by customer" field. In this install it
            // is the repair module's `defects` tag input, stored as a JSON array
            // of {"value":"..."} objects. Normalise it to a plain array of strings
            // so the website can render each problem as its own pill. Falls back
            // gracefully if the value is a plain string or empty.
            $problems = [];
            if (isset($job->problem_reported) && trim((string) $job->problem_reported) !== '') {
                $raw     = (string) $job->problem_reported;
                $decoded = json_decode($raw, true);
                if (is_array($decoded)) {
                    foreach ($decoded as $item) {
                        if (is_array($item) && isset($item['value'])) {
                            $val = trim((string) $item['value']);
                        } elseif (is_string($item)) {
                            $val = trim($item);
                        } else {
                            $val = '';
                        }
                        if ($val !== '') {
                            $problems[] = $val;
                        }
                    }
                } else {
                    // Not JSON — treat the whole value as a single problem entry.
                    $problems[] = trim($raw);
                }
            }

            // 4) Activities from activity_log (Spatie): status changes only. The filter is in
            // the query, so 50 means 50 status changes (notification lines used to use it up).
            $subjectType = 'Modules\\Repair\\Entities\\JobSheet';

            $activitiesQuery = DB::table('activity_log as al')
                ->leftJoin('users as u', 'u.id', '=', 'al.causer_id')
                ->where('al.subject_type', $subjectType)
                ->where('al.subject_id', $job->job_sheet_id)
                ->where('al.description', 'status_changed')
                ->orderBy('al.id', 'desc')
                ->limit(50)
                ->get([
                    'al.description',
                    'al.properties',
                    'al.created_at',
                    'u.surname',
                    'u.first_name',
                    'u.last_name',
                ]);

            $activity_list = [];

            foreach ($activitiesQuery as $a) {
                $props = json_decode($a->properties, true) ?: [];
                $updated_status = $props['updated_status'] ?? '';
                $update_note    = $props['update_note'] ?? '';

                $by = trim(
                    ($a->surname ?? '') . ' ' .
                    ($a->first_name ?? '') . ' ' .
                    ($a->last_name ?? '')
                );

                if (empty($by)) {
                    $by = 'Service Team';
                }

                $activity_list[] = [
                    'date' => $a->created_at,
                    'action' => 'Status changed to "' . $updated_status . '"',
                    'status' => $updated_status,
                    'by' => $by,
                    'note' => $update_note,
                ];
            }

            // 5) Fetch Documents/Media for this Job Sheet
            $mediaFiles = DB::table('media')
                ->where('model_type', $subjectType)
                ->where('model_id', $job->job_sheet_id)
                ->pluck('file_name');

            $documents = [];
            foreach ($mediaFiles as $file) {
                // Generate the public URL to view the image
                $documents[] = url('uploads/media/' . $file);
            }

            // 5b) Parts used: the job sheet's "Add parts" list ({variation_id: {quantity}}),
            // named the way the job sheet page names them. A failure here must never
            // take the whole status answer down with it.
            $parts_used = [];
            try {
                $raw_parts = is_string($job->parts ?? null) ? json_decode($job->parts, true) : null;
                if (is_array($raw_parts) && $raw_parts) {
                    $rows = DB::table('variations as v')
                        ->join('products as p', 'p.id', '=', 'v.product_id')
                        ->leftJoin('units as u', 'u.id', '=', 'p.unit_id')
                        ->whereIn('v.id', array_map('intval', array_keys($raw_parts)))
                        ->get(['v.id', 'v.name as variation', 'p.name as product', 'p.image as product_image', 'u.short_name as unit']);
                    // A variation can have its own picture (media); otherwise the product's.
                    $var_images = [];
                    $media = DB::table('media')
                        ->where('model_type', 'App\\Variation')
                        ->whereIn('model_id', array_map('intval', array_keys($raw_parts)))
                        ->orderBy('id')
                        ->get(['model_id', 'file_name']);
                    foreach ($media as $m) {
                        if (! isset($var_images[$m->model_id]) && preg_match('/\.(jpe?g|png|webp|gif)$/i', (string) $m->file_name)) {
                            $var_images[$m->model_id] = url('uploads/media/' . rawurlencode($m->file_name));
                        }
                    }
                    foreach ($rows as $row) {
                        $qty  = (float) ($raw_parts[$row->id]['quantity'] ?? 0);
                        $name = trim((string) $row->product);
                        if ($row->variation && strtoupper((string) $row->variation) !== 'DUMMY') {
                            $name .= ' - ' . trim((string) $row->variation);
                        }
                        if ($name !== '' && $qty > 0) {
                            $image = $var_images[$row->id] ?? '';
                            if ($image === '' && ! empty($row->product_image)) {
                                $image = url('uploads/img/' . rawurlencode($row->product_image));
                            }
                            $parts_used[] = ['name' => $name, 'quantity' => $qty, 'unit' => (string) ($row->unit ?? ''), 'image' => $image];
                        }
                    }
                }
            } catch (Exception $e) {
                Log::warning('RepairStatusApiController parts_used: ' . $e->getMessage());
            }

            // 6) Final response
            $payload = [
                'success' => true,
                'api_version' => self::API_VERSION,
                'data' => [
                    'customer_name'        => $job->customer_name ?? '',
                    // Server to server only: the website checks "last 4 digits" against it
                    // and never passes it on to a browser.
                    'customer_mobile'      => $job->customer_mobile ?? '',
                    'job_sheet_no'         => $job->job_sheet_no ?? '',
                    'status'               => $job->status_name ?? '',
                    'status_color'         => $job->status_color ?? '',
                    'status_completed'     => (bool) ($job->status_is_completed ?? false),
                    'serial_number'        => $job->serial_no ?? '',
                    'device'               => 'AUN Projector',
                    'device_model'         => $job->device_model_name ?? '',
                    'problem_reported'     => $problems,
                    'delivery_date'        => $job->delivery_date ?? '',
                    'estimated_cost'       => $job->estimated_cost ?? '',
                    'created_at'           => $job->created_at ?? '',
                    // Newly added custom fields:
                    'accessories_received' => $job->custom_field_1 ?? '',
                    'warranty'             => $job->custom_field_2 ?? '',
                    'order_number'         => $job->custom_field_3 ?? '',
                    // Attached documents/images:
                    'documents'            => $documents,
                    // Parts added on the job sheet:
                    'parts_used'           => $parts_used,
                    // Activity logs:
                    'activities'           => $activity_list,
                ]
            ];
            if ($want_all) {
                $payload['jobs'] = $jobs;
            }

            return $cors(response()->json($payload, 200));

        } catch (Exception $e) {
            // Log server error
            Log::error('RepairStatusApiController error: ' . $e->getMessage(), [
                'trace' => $e->getTraceAsString()
            ]);

            return $cors(response()->json(['success' => false, 'message' => 'Server error'], 500));
        }
    }

    /**
     * Match a contact's mobile however it was typed in the ERP. The common spellings go
     * through the index; anything else (spaces, dashes) is caught by comparing digits.
     */
    private function whereMobile($q, $query)
    {
        $digits = preg_replace('/\D+/', '', (string) $query);
        if (strpos($digits, '880') === 0) {
            $digits = substr($digits, 2);          // 8801X... -> 01X...
        } elseif (strlen($digits) === 10 && $digits[0] === '1') {
            $digits = '0' . $digits;               // 1X... -> 01X...
        }
        if (! preg_match('/^01\d{9}$/', $digits)) {
            $q->where('c.mobile', $query);         // not a BD mobile: exact, as before
            return;
        }
        $variants = [$digits, '88' . $digits, '+88' . $digits, substr($digits, 1)];
        $q->where(function ($w) use ($variants, $digits) {
            $w->whereIn('c.mobile', $variants)
              ->orWhereRaw(
                  "RIGHT(REPLACE(REPLACE(REPLACE(REPLACE(c.mobile, ' ', ''), '-', ''), '+', ''), '.', ''), 10) = ?",
                  [substr($digits, 1)]
              );
        });
    }

    /**
     * Which column stores the customer-reported problem text. The Repair module's column
     * name varies between installs, so pick the first known one that exists (selecting a
     * missing column would break the whole endpoint). Remembered for a day: this used to
     * ask the database for the table layout on every single request.
     */
    private function problemColumn()
    {
        return Cache::remember('repair_status_api_problem_col', 86400, function () {
            $rjs_columns = Schema::getColumnListing('repair_job_sheets');
            foreach ([
                'problem_reported_by_customer',
                'problem_reported',
                'reported_problem',
                'customer_problem',
                'customer_complaint',
                'problem_description',
                'problem',
                'complaint',
                'defects',
            ] as $cand) {
                if (in_array($cand, $rjs_columns, true)) {
                    return $cand;
                }
            }
            return '';
        }) ?: null;
    }
}
