<?php

namespace App\Http\Controllers\Admin;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Jobs\AuditGdapRelationshipsJob;
use App\Models\Client;
use App\Models\GdapRelationship;
use App\Services\Gdap\GdapGraphClient;
use App\Services\Gdap\GdapGraphException;
use App\Services\Gdap\GdapManagementService;
use App\Services\Gdap\GdapRelationshipAssessor;
use App\Services\Gdap\GdapRoleSet;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class GdapController extends Controller
{
    public function __construct(
        private GdapRelationshipAssessor $assessor,
        private GdapManagementService $management,
        private GdapGraphClient $graph,
    ) {}

    /**
     * Cross-client GDAP overview: sortable by expiry, filterable by state.
     */
    public function index(Request $request): View
    {
        Gate::authorize('view-gdap');

        $accessibleIds = $request->user()->accessibleClientIds();
        $clients = Client::query()
            ->whereIn('id', $accessibleIds)
            ->where('is_active', true)
            ->with('gdapRelationships')
            ->orderBy('name')
            ->get();

        $filter = (string) $request->query('filter', 'all');
        $sort = (string) $request->query('sort', 'expiry_asc');
        $now = now();
        $standardGroupId = GdapRoleSet::primaryGroupId();
        $standardRoleIds = GdapRoleSet::ids();

        $rows = [];
        $counts = [
            'all' => 0,
            'expired' => 0,
            'expiring_14' => 0,
            'expiring_60' => 0,
            'no_groups' => 0,
            'missing_roles' => 0,
            'pending' => 0,
            'no_relationship' => 0,
            'healthy' => 0,
        ];

        foreach ($clients as $client) {
            $relArrays = [];
            $assignmentsByRel = [];
            foreach ($client->gdapRelationships as $rel) {
                $relArrays[] = $rel->toAssessorArray();
                $assignmentsByRel[$rel->relationship_id] = is_array($rel->access_assignments_json)
                    ? $rel->access_assignments_json
                    : [];
            }

            $assessment = $this->assessor->assessTenant(
                $relArrays,
                $assignmentsByRel,
                $standardGroupId,
                $standardRoleIds,
                $now,
            );

            $flags = $assessment['flags'];
            $counts['all']++;
            if (in_array('expired', $flags, true)) {
                $counts['expired']++;
            }
            if (in_array('expiring_14', $flags, true)) {
                $counts['expiring_14']++;
            }
            if (in_array('expiring_14', $flags, true) || in_array('expiring_60', $flags, true)) {
                $counts['expiring_60']++;
            }
            if (in_array('no_groups', $flags, true) || in_array('partial_groups', $flags, true)) {
                $counts['no_groups']++;
            }
            if (in_array('missing_roles', $flags, true)) {
                $counts['missing_roles']++;
            }
            if (in_array('pending', $flags, true)) {
                $counts['pending']++;
            }
            if (in_array('no_relationship', $flags, true)) {
                $counts['no_relationship']++;
            }
            if (in_array('healthy', $flags, true)) {
                $counts['healthy']++;
            }

            $matchesFilter = match ($filter) {
                'expired' => in_array('expired', $flags, true),
                'expiring_14' => in_array('expiring_14', $flags, true),
                'expiring_60' => in_array('expiring_14', $flags, true) || in_array('expiring_60', $flags, true),
                'no_groups' => in_array('no_groups', $flags, true) || in_array('partial_groups', $flags, true),
                'missing_roles' => in_array('missing_roles', $flags, true),
                'pending' => in_array('pending', $flags, true),
                'no_relationship' => in_array('no_relationship', $flags, true),
                'healthy' => in_array('healthy', $flags, true),
                default => true,
            };

            if (! $matchesFilter) {
                continue;
            }

            $rows[] = [
                'client' => $client,
                'assessment' => $assessment,
                'snapshot' => is_array($client->gdap_snapshot) ? $client->gdap_snapshot : null,
            ];
        }

        usort($rows, function (array $a, array $b) use ($sort): int {
            if ($sort === 'name') {
                return strcasecmp($a['client']->name, $b['client']->name);
            }

            $da = $a['assessment']['days_until_expiry'];
            $db = $b['assessment']['days_until_expiry'];

            // Put clients without an expiry date at the bottom on ascending sort.
            $nullRankA = $da === null ? 1 : 0;
            $nullRankB = $db === null ? 1 : 0;
            if ($nullRankA !== $nullRankB) {
                return $nullRankA <=> $nullRankB;
            }

            if ($da !== $db) {
                return $sort === 'expiry_desc' ? ($db <=> $da) : ($da <=> $db);
            }

            return strcasecmp($a['client']->name, $b['client']->name);
        });

        return view('admin.gdap.index', [
            'rows' => $rows,
            'counts' => $counts,
            'filter' => $filter,
            'sort' => $sort,
            'gdapEnabled' => (bool) config('services.gdap.enabled'),
            'gdapConfigured' => $this->graph->isConfigured(),
            'authMode' => $this->graph->authMode(),
            'canManageGdap' => Gate::allows('manage-gdap'),
            'templateName' => (string) config('gdap.template_name', 'OnIT - Standard GDAP'),
        ]);
    }

    /**
     * Per-client GDAP detail: all relationships, roles, groups, flags, actions, audit log.
     */
    public function show(Request $request, Client $client): View
    {
        Gate::authorize('view-gdap');
        $this->authorize('view', $client);

        $client->load(['gdapRelationships', 'gdapAuditLogs.user']);

        $relArrays = [];
        $assignmentsByRel = [];
        $modelsByRelId = [];

        foreach ($client->gdapRelationships as $rel) {
            $relArrays[] = $rel->toAssessorArray();
            $assignmentsByRel[$rel->relationship_id] = is_array($rel->access_assignments_json)
                ? $rel->access_assignments_json
                : [];
            $modelsByRelId[$rel->relationship_id] = $rel;
        }

        $assessment = $this->assessor->assessTenant(
            $relArrays,
            $assignmentsByRel,
            GdapRoleSet::primaryGroupId(),
            GdapRoleSet::ids(),
            now(),
        );

        $clientAdminContacts = $client->users()
            ->where('is_active', true)
            ->where('role', UserRole::ClientAdmin->value)
            ->orderBy('name')
            ->get(['id', 'name', 'email']);

        return view('admin.gdap.show', [
            'client' => $client,
            'assessment' => $assessment,
            'modelsByRelId' => $modelsByRelId,
            'auditLogs' => $client->gdapAuditLogs->take(30),
            'clientAdminContacts' => $clientAdminContacts,
            'standardRoles' => GdapRoleSet::roles(),
            'standardGroups' => GdapRoleSet::standardGroups(),
            'templateName' => (string) config('gdap.template_name', 'OnIT - Standard GDAP'),
            'autoExtendDuration' => GdapRoleSet::autoExtendDuration(),
            'gdapEnabled' => (bool) config('services.gdap.enabled'),
            'gdapConfigured' => $this->graph->isConfigured(),
            'authMode' => $this->graph->authMode(),
            'canManageGdap' => Gate::allows('manage-gdap'),
        ]);
    }

    /**
     * Queue read-only GDAP refresh for all active clients.
     */
    public function refreshAll(): RedirectResponse
    {
        Gate::authorize('manage-gdap');

        if (! config('services.gdap.enabled')) {
            return redirect()
                ->route('admin.gdap.index')
                ->with('error', 'GDAP is disabled (GDAP_ENABLED=false).');
        }

        AuditGdapRelationshipsJob::dispatch();

        return redirect()
            ->route('admin.gdap.index')
            ->with('success', 'GDAP sync queued for all active clients. Refresh this page in a minute.');
    }

    /**
     * Create or renew a relationship from the "OnIT - Standard GDAP" template.
     */
    public function create(Request $request, Client $client): RedirectResponse
    {
        Gate::authorize('manage-gdap');
        $this->authorize('update', $client);

        try {
            $relationship = $this->management->createStandardRelationship($client, $request->user());
        } catch (GdapGraphException|\InvalidArgumentException $e) {
            return redirect()
                ->route('admin.clients.gdap.show', $client)
                ->with('error', $e->getMessage());
        }

        return redirect()
            ->route('admin.clients.gdap.show', $client)
            ->with('success', "Created '{$relationship->display_name}' and locked it for approval. Copy or email the approval link below.");
    }

    /**
     * Assign the standard security group(s) to an existing active relationship.
     */
    public function assignGroups(Request $request, Client $client, GdapRelationship $relationship): RedirectResponse
    {
        Gate::authorize('manage-gdap');
        $this->authorize('update', $client);

        abort_unless($relationship->client_id === $client->id, 404);

        try {
            $result = $this->management->assignStandardGroups($client, $relationship, $request->user());
        } catch (GdapGraphException|\InvalidArgumentException $e) {
            return redirect()
                ->route('admin.clients.gdap.show', $client)
                ->with('error', $e->getMessage());
        }

        $assignedCount = count($result['assigned_role_ids']);
        $missing = $result['missing_standard_roles'];

        if ($missing !== []) {
            return redirect()
                ->route('admin.clients.gdap.show', $client)
                ->with(
                    'warning',
                    "Assigned standard security group(s) to {$assignedCount} available role(s). "
                    .'This relationship is still missing '.count($missing).' standard role(s) ('
                    .implode(', ', $missing)
                    .'). Roles cannot be added to an existing relationship - use "Create standard GDAP relationship" to replace it.'
                );
        }

        return redirect()
            ->route('admin.clients.gdap.show', $client)
            ->with('success', "Assigned standard security group(s) to all {$assignedCount} standard roles.");
    }

    /**
     * Email the approval link for a pending relationship to a client admin contact.
     */
    public function emailApproval(Request $request, Client $client, GdapRelationship $relationship): RedirectResponse
    {
        Gate::authorize('manage-gdap');
        $this->authorize('update', $client);

        abort_unless($relationship->client_id === $client->id, 404);

        $validated = $request->validate([
            'recipient_email' => ['required', 'email', 'max:255'],
        ]);

        try {
            $this->management->emailApprovalLink($client, $relationship, (string) $validated['recipient_email'], $request->user());
        } catch (GdapGraphException|\InvalidArgumentException $e) {
            return redirect()
                ->route('admin.clients.gdap.show', $client)
                ->with('error', $e->getMessage());
        }

        return redirect()
            ->route('admin.clients.gdap.show', $client)
            ->with('success', 'Approval link emailed to '.$validated['recipient_email'].'.');
    }
}
