const TERMINAL_RUN_STATUSES = new Set(['completed', 'failed', 'skipped']);

export function collectAgentIdsForFlow(flow) {
    const ids = new Set();

    if (flow?.agent_id) {
        ids.add(flow.agent_id);
    }

    for (const node of flow?.flow_graph?.nodes ?? []) {
        if (node?.type === 'agent' && node?.agent_id) {
            ids.add(node.agent_id);
        }
    }

    return ids;
}

/**
 * @param {Array<{ id: string, recent_runs?: Array<{ id: string }> }>} agents
 * @param {Set<string>} agentIds
 * @returns {Set<string>}
 */
export function collectRecentRunIds(agents, agentIds) {
    const ids = new Set();

    for (const agent of agents ?? []) {
        if (!agentIds.has(agent.id)) {
            continue;
        }

        for (const run of agent.recent_runs ?? []) {
            if (run?.id) {
                ids.add(run.id);
            }
        }
    }

    return ids;
}

/**
 * @param {Array<{ id: string, recent_runs?: Array<{ id: string, status?: string }> }>} agents
 * @param {Set<string>} agentIds
 * @param {Set<string>} baselineRunIds
 */
export function asyncManualRunSettled(agents, agentIds, baselineRunIds) {
    for (const agent of agents ?? []) {
        if (!agentIds.has(agent.id)) {
            continue;
        }

        for (const run of agent.recent_runs ?? []) {
            if (!run?.id || baselineRunIds.has(run.id)) {
                continue;
            }

            if (TERMINAL_RUN_STATUSES.has(run.status ?? '')) {
                return true;
            }
        }
    }

    return false;
}

/**
 * @param {{ rows?: Array<{ id: string, automation_id?: string }> } | null | undefined} audit
 * @param {string | undefined} flowId
 */
export function collectAuditRunIdsForFlow(audit, flowId) {
    const ids = new Set();

    if (!flowId) {
        return ids;
    }

    for (const row of audit?.rows ?? []) {
        if (row?.automation_id !== flowId) {
            continue;
        }

        if (row?.id) {
            ids.add(row.id);
        }
    }

    return ids;
}

/**
 * @param {{ rows?: Array<{ id: string, automation_id?: string, trigger_kind?: string, status?: string }> } | null | undefined} audit
 * @param {string | undefined} flowId
 * @param {Set<string>} baselineRunIds
 */
export function auditFlowManualRunSettled(audit, flowId, baselineRunIds) {
    if (!flowId) {
        return false;
    }

    for (const row of audit?.rows ?? []) {
        if (row?.automation_id !== flowId) {
            continue;
        }

        if (row?.trigger_kind !== 'manual') {
            continue;
        }

        if (!row?.id || baselineRunIds.has(row.id)) {
            continue;
        }

        if (TERMINAL_RUN_STATUSES.has(row.status ?? '')) {
            return true;
        }
    }

    return false;
}

export function mergeRunIdSets(...sets) {
    const merged = new Set();

    for (const set of sets) {
        for (const id of set) {
            merged.add(id);
        }
    }

    return merged;
}

export const ASYNC_RUN_POLL_MS = 2000;
export const ASYNC_RUN_POLL_MAX = 15;