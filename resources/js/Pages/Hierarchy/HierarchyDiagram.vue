<template>
    <div class="diagram-shell">
        <div class="diagram-viewport">
            <div class="diagram-canvas" :style="canvasStyle">
                <svg
                    class="diagram-lines"
                    :viewBox="`0 0 ${layout.width} ${layout.height}`"
                    aria-hidden="true"
                >
                    <defs>
                        <marker
                            id="diagram-arrow"
                            markerWidth="8"
                            markerHeight="8"
                            refX="7"
                            refY="4"
                            orient="auto"
                            markerUnits="userSpaceOnUse"
                        >
                            <path d="M0,0 L0,8 L8,4 z" fill="#008060" />
                        </marker>
                        <marker
                            id="diagram-arrow-incoming"
                            markerWidth="8"
                            markerHeight="8"
                            refX="7"
                            refY="4"
                            orient="auto"
                            markerUnits="userSpaceOnUse"
                        >
                            <path d="M0,0 L0,8 L8,4 z" fill="#2c6ecb" />
                        </marker>
                    </defs>
                    <template v-if="!displayedTransitions.length">
                        <path
                            v-for="arrow in layout.levelArrows"
                            :key="arrow.from"
                            :d="arrow.path"
                            class="diagram-line diagram-line-muted"
                            marker-end="url(#diagram-arrow)"
                        />
                    </template>
                    <path
                        v-for="arrow in layout.transitionArrows"
                        :key="`${arrow.from}-${arrow.to}`"
                        :d="arrow.path"
                        :class="[
                            'diagram-line',
                            isAllConnections ? 'diagram-line-overview' : 'diagram-transition-line',
                            connectionDirectionClass(arrow),
                            {
                                'diagram-line-overview-selected': isOverviewArrowSelected(arrow),
                                'diagram-line-interactive': isArrowInteractive(arrow),
                            },
                        ]"
                        :marker-end="markerForArrow(arrow)"
                        @click.stop="isArrowInteractive(arrow) && selectTransition(arrow)"
                    />
                </svg>
                <div
                    v-for="level in layout.levels"
                    :key="`frame-${level.number}`"
                    class="diagram-level-frame"
                    :style="{
                        left: `${level.x}px`,
                        top: `${level.frameY}px`,
                        width: `${level.width}px`,
                        height: `${level.height}px`,
                    }"
                ></div>
                <div
                    v-for="level in layout.levels"
                    :key="level.number"
                    class="diagram-level-label"
                    :style="{ top: `${level.y + 8}px` }"
                    ><span>Зарплатный уровень {{ level.number }}</span
                    ><small>{{ formatLevelRange(level) }}</small></div
                >
                <button
                    v-for="node in layout.nodes"
                    :key="node.id"
                    type="button"
                    class="diagram-node"
                    :class="{
                        'diagram-node-selected': activeNodeId === node.id,
                        'diagram-node-target': transitionTargetIds.has(node.id),
                    }"
                    :style="{ left: `${node.x}px`, top: `${node.y}px` }"
                    :title="node.title"
                    @click="selectNode(node)"
                >
                    <span class="diagram-node-title"
                        ><span class="diagram-node-title-text">{{ node.title }}</span></span
                    >
                    <span v-if="node.group_title" class="diagram-node-group">{{
                        node.group_title
                    }}</span>
                    <span class="diagram-node-meta"
                        >Медиана {{ formatSalary(node.market_salary_median) }}</span
                    >
                    <span class="diagram-node-sample"
                        >{{ node.market_salary_sample_size }} вакансий с зарплатой</span
                    >
                </button>
            </div>
        </div>
        <section
            v-if="activeNode && !selectedConnection"
            class="diagram-inspector"
            aria-live="polite"
        >
            <div class="diagram-inspector-header">
                <div
                    ><p class="diagram-inspector-label">Выбрана профессия</p
                    ><h3>{{ activeNode.title }}</h3></div
                >
                <div class="diagram-inspector-actions">
                    <button
                        type="button"
                        class="diagram-details-button"
                        @click="emit('show-details', activeNode)"
                        >Подробнее о профессии</button
                    >
                    <button
                        type="button"
                        class="diagram-inspector-close"
                        aria-label="Закрыть переходы"
                        @click="clearSelection"
                        >×</button
                    >
                </div>
            </div>
            <p class="diagram-no-transitions"
                >Нажмите на связанную стрелку, чтобы посмотреть общие навыки и то, что стоит
                добавить для перехода.</p
            >
        </section>
        <section v-if="selectedConnection" class="diagram-inspector" aria-live="polite">
            <div class="diagram-inspector-header">
                <div
                    ><p class="diagram-inspector-label">Переход между профессиями</p
                    ><h3>{{ transitionDetailsTitle }}</h3></div
                >
                <button
                    type="button"
                    class="diagram-inspector-close"
                    aria-label="Закрыть сведения о переходе"
                    @click="selectedConnection = null"
                    >×</button
                >
            </div>
            <div class="transition-details">
                <p v-if="selectedConnection.common_skills?.length" class="transition-common"
                    >Общее в вакансиях обеих профессий:
                    {{ selectedConnection.common_skills.map((skill) => skill.title).join(', ') }}</p
                >
                <p v-else class="transition-common">Общих навыков в вакансиях почти нет.</p>
                <p v-if="selectedConnection.missing_skills?.length" class="transition-skills"
                    >Для перехода стоит добавить:
                    {{
                        selectedConnection.missing_skills
                            .map((skill) => `${skill.title} (${skill.percent}%)`)
                            .join(', ')
                    }}</p
                >
                <p v-else class="transition-skills">Явных недостающих навыков не найдено.</p>
            </div>
        </section>
    </div>
</template>

<script setup>
import { computed, ref, watch } from 'vue';

const props = defineProps({
    nodes: { type: Array, required: true },
    transitions: { type: Array, default: () => [] },
    selectedId: { type: Number, default: null },
    connectionMode: { type: String, default: 'outgoing' },
    useGlobalSalaryLevels: { type: Boolean, default: false },
});
const emit = defineEmits(['select', 'show-details']);
const CARD_WIDTH = 200;
const CARD_HEIGHT = 120;
const NODE_GAP = 32;
const LEVEL_GAP = 72;
const LEFT_PADDING = 106;
const TOP_PADDING = 28;
const formatSalary = (value) => new Intl.NumberFormat('ru-RU').format(value) + ' ₽';
const nodeById = computed(() => new Map(props.nodes.map((node) => [node.id, node])));
const activeNodeId = computed(() => props.selectedId);
const activeNode = computed(() => nodeById.value.get(activeNodeId.value) || null);
const selectedConnection = ref(null);
const isAllConnections = computed(() => props.connectionMode === 'all');
const displayLevel = (node) =>
    Number(props.useGlobalSalaryLevels ? node.diagram_level : node.market_level);
const lowestMarketLevel = computed(() => Math.min(...props.nodes.map(displayLevel)));
const highestMarketLevel = computed(() => Math.max(...props.nodes.map(displayLevel)));
const noTransitionsMessage = computed(() => {
    if (!activeNode.value) return '';

    if (isAllConnections.value) {
        return 'Для этой профессии пока нет подтверждённых связей с другими профессиями на карте.';
    }

    if (
        props.connectionMode === 'outgoing' &&
        displayLevel(activeNode.value) === highestMarketLevel.value
    ) {
        return 'Эта профессия находится на верхнем зарплатном уровне выбранного направления. На карте нет более высоких профессий для дальнейшего перехода.';
    }

    if (
        props.connectionMode === 'incoming' &&
        displayLevel(activeNode.value) === lowestMarketLevel.value
    ) {
        return 'Эта профессия находится на начальном зарплатном уровне выбранного направления. На карте нет более ранних профессий, из которых можно перейти в неё.';
    }

    return props.connectionMode === 'incoming'
        ? 'Для этой профессии пока не удалось подтвердить переходы из профессий более раннего зарплатного уровня.'
        : 'Для этой профессии пока не удалось подтвердить переходы к профессиям более высокого зарплатного уровня.';
});
const displayedTransitions = computed(() => (isAllConnections.value ? props.transitions : []));
const transitionDetailsTitle = computed(() => {
    if (!selectedConnection.value) return '';
    const source =
        nodeById.value.get(selectedConnection.value.from_category_id)?.title ||
        'Исходная профессия';
    const target =
        nodeById.value.get(selectedConnection.value.to_category_id)?.title || 'Следующая профессия';
    return `${source} → ${target}`;
});
const transitionTargetIds = computed(() => {
    if (isAllConnections.value) {
        return new Set(
            displayedTransitions.value
                .filter(
                    (transition) =>
                        Number(transition.from_category_id) === Number(activeNodeId.value) ||
                        Number(transition.to_category_id) === Number(activeNodeId.value),
                )
                .map((transition) =>
                    Number(transition.from_category_id) === Number(activeNodeId.value)
                        ? transition.to_category_id
                        : transition.from_category_id,
                ),
        );
    }

    return new Set(
        selectedTransitions.value.map((transition) =>
            props.connectionMode === 'incoming'
                ? transition.from_category_id
                : transition.to_category_id,
        ),
    );
});

const layout = computed(() => {
    const byLevel = new Map();
    props.nodes.forEach((node) => {
        const level = displayLevel(node);
        if (!byLevel.has(level)) byLevel.set(level, []);
        byLevel.get(level).push(node);
    });
    const maxCount = Math.max(1, ...[...byLevel.values()].map((nodes) => nodes.length));
    const levelNumbers = [...byLevel.keys()].sort((first, second) => first - second);
    const width = Math.max(
        760,
        LEFT_PADDING * 2 + maxCount * CARD_WIDTH + Math.max(0, maxCount - 1) * NODE_GAP,
    );
    const positioned = [];
    levelNumbers.forEach((level, index) => {
        const nodes = (byLevel.get(level) || []).sort(
            (a, b) => Number(a.market_salary_median) - Number(b.market_salary_median),
        );
        const rowWidth = nodes.length * CARD_WIDTH + Math.max(0, nodes.length - 1) * NODE_GAP;
        const firstX = (width - rowWidth) / 2 + CARD_WIDTH / 2;
        const y = TOP_PADDING + index * (CARD_HEIGHT + LEVEL_GAP);
        nodes.forEach((node, nodeIndex) =>
            positioned.push({ ...node, x: firstX + nodeIndex * (CARD_WIDTH + NODE_GAP), y }),
        );
    });
    const levels = levelNumbers.map((number, index) => {
        const y = TOP_PADDING + index * (CARD_HEIGHT + LEVEL_GAP);
        const salaries = (byLevel.get(number) || [])
            .map((node) => Number(node.market_salary_median))
            .filter(Boolean);
        return {
            number,
            y,
            x: LEFT_PADDING - 10,
            width: width - LEFT_PADDING - 14,
            frameY: y - 10,
            height: CARD_HEIGHT + 20,
            minSalary: Math.min(...salaries),
            maxSalary: Math.max(...salaries),
        };
    });
    const levelArrows = levels.slice(0, -1).map((level, index) => {
        const next = levels[index + 1];
        const x = width / 2;
        return {
            from: level.number,
            path: `M ${x} ${level.frameY + level.height} V ${next.frameY}`,
        };
    });
    const positionedById = new Map(positioned.map((node) => [node.id, node]));
    const connectionSide = (from, to) => {
        const horizontalDistance = to.x - from.x;
        const verticalDistance = to.y + CARD_HEIGHT / 2 - (from.y + CARD_HEIGHT / 2);

        if (Math.abs(horizontalDistance) > Math.abs(verticalDistance)) {
            return horizontalDistance > 0 ? 'right' : 'left';
        }

        return verticalDistance > 0 ? 'bottom' : 'top';
    };
    const oppositeSide = (side) =>
        ({ top: 'bottom', bottom: 'top', left: 'right', right: 'left' })[side];
    const connectionRows = displayedTransitions.value
        .map((transition) => {
            const source = positionedById.get(transition.from_category_id);
            const target = positionedById.get(transition.to_category_id);
            if (!source || !target) return null;

            const sourceSide = connectionSide(source, target);
            return { source, target, transition, sourceSide, targetSide: oppositeSide(sourceSide) };
        })
        .filter(Boolean);

    const ports = new Map();
    const addPort = (node, side, connection, other) => {
        const key = `${node.id}:${side}`;
        if (!ports.has(key)) ports.set(key, []);
        ports.get(key).push({ connection, other });
    };
    connectionRows.forEach((connection) => {
        addPort(connection.source, connection.sourceSide, connection, connection.target);
        addPort(connection.target, connection.targetSide, connection, connection.source);
    });
    ports.forEach((items) => {
        items.sort(
            (first, second) => first.other.x - second.other.x || first.other.y - second.other.y,
        );
        items.forEach((item, index) => {
            item.offset = (index + 1) / (items.length + 1);
        });
    });
    const anchorFor = (node, side, connection) => {
        const items = ports.get(`${node.id}:${side}`) || [];
        const offset = items.find((item) => item.connection === connection)?.offset ?? 0.5;
        const inset = 18;
        const horizontal = node.x - CARD_WIDTH / 2 + inset + (CARD_WIDTH - inset * 2) * offset;
        const vertical = node.y + inset + (CARD_HEIGHT - inset * 2) * offset;
        if (side === 'top') return { x: horizontal, y: node.y };
        if (side === 'bottom') return { x: horizontal, y: node.y + CARD_HEIGHT };
        if (side === 'left') return { x: node.x - CARD_WIDTH / 2, y: vertical };
        return { x: node.x + CARD_WIDTH / 2, y: vertical };
    };

    const transitionArrows = connectionRows
        .map((connection) => {
            const { source, target, transition } = connection;
            if (isAllConnections.value) {
                const start = anchorFor(source, connection.sourceSide, connection);
                const end = anchorFor(target, connection.targetSide, connection);
                return {
                    from: source.id,
                    to: target.id,
                    transition,
                    path: `M ${start.x} ${start.y} L ${end.x} ${end.y}`,
                };
            }
            const movesDown = target.y > source.y;
            const sourceY = movesDown ? source.y + CARD_HEIGHT : source.y;
            const targetY = movesDown ? target.y : target.y + CARD_HEIGHT;
            const levelDistance = displayLevel(target) - displayLevel(source);
            if (props.connectionMode === 'incoming') {
                if (levelDistance === 1) {
                    const middleY = sourceY + (targetY - sourceY) / 2;
                    return {
                        from: source.id,
                        to: target.id,
                        path: `M ${target.x} ${targetY} V ${middleY} H ${source.x} V ${sourceY}`,
                    };
                }

                const laneX = width - 16;
                return {
                    from: source.id,
                    to: target.id,
                    path: `M ${target.x} ${targetY} V ${targetY - 16} H ${laneX} V ${sourceY + 16} H ${source.x} V ${sourceY}`,
                };
            }
            if (Math.abs(levelDistance) === 1) {
                const middleY = sourceY + (targetY - sourceY) / 2;
                return {
                    from: source.id,
                    to: target.id,
                    transition,
                    path: `M ${source.x} ${sourceY} V ${middleY} H ${target.x} V ${targetY}`,
                };
            }

            const laneX = width - 16;
            const direction = movesDown ? 1 : -1;
            const sourceExitY = sourceY + direction * 16;
            const targetEntryY = targetY - direction * 16;
            return {
                from: source.id,
                to: target.id,
                transition,
                path: `M ${source.x} ${sourceY} V ${sourceExitY} H ${laneX} V ${targetEntryY} H ${target.x} V ${targetY}`,
            };
        })
        .filter(Boolean);
    return {
        width,
        height:
            TOP_PADDING +
            levelNumbers.length * CARD_HEIGHT +
            Math.max(0, levelNumbers.length - 1) * LEVEL_GAP +
            28,
        nodes: positioned,
        levelArrows,
        transitionArrows,
        levels,
    };
});
const canvasStyle = computed(() => ({
    width: `${layout.value.width}px`,
    height: `${layout.value.height}px`,
}));
const formatLevelRange = (level) =>
    level.minSalary === level.maxSalary
        ? formatSalary(level.minSalary)
        : `${formatSalary(level.minSalary)} - ${formatSalary(level.maxSalary)}`;
const selectNode = (node) => {
    selectedConnection.value = null;
    emit('select', node);
};
const selectTransition = (arrow) => {
    selectedConnection.value = arrow.transition || null;
};
const isOverviewArrowSelected = (arrow) =>
    isAllConnections.value &&
    activeNodeId.value !== null &&
    (Number(arrow.from) === Number(activeNodeId.value) ||
        Number(arrow.to) === Number(activeNodeId.value));
const isArrowInteractive = (arrow) =>
    activeNodeId.value !== null &&
    (Number(arrow.from) === Number(activeNodeId.value) ||
        Number(arrow.to) === Number(activeNodeId.value));
const connectionDirectionClass = (arrow) => {
    if (!isAllConnections.value || activeNodeId.value === null) return '';
    if (Number(arrow.from) === Number(activeNodeId.value)) return 'diagram-line-outgoing';
    if (Number(arrow.to) === Number(activeNodeId.value)) return 'diagram-line-incoming';
    return 'diagram-line-overview-muted';
};
const markerForArrow = (arrow) =>
    connectionDirectionClass(arrow) === 'diagram-line-incoming'
        ? 'url(#diagram-arrow-incoming)'
        : 'url(#diagram-arrow)';
const clearSelection = () => {
    selectedConnection.value = null;
    emit('select', null);
};
watch(
    () => props.nodes,
    () => {
        selectedConnection.value = null;
    },
);
</script>

<style scoped>
.diagram-shell {
    position: relative;
}
.transition-list {
    display: grid;
    gap: 7px;
    margin-top: 10px;
}
.transition-details {
    display: grid;
    gap: 8px;
    margin-top: 12px;
}
.transition-item {
    display: grid;
    width: 100%;
    gap: 3px;
    border: 1px solid #dfe3e0;
    border-left: 3px solid #008060;
    border-radius: 8px;
    background: #fff;
    padding: 10px 12px;
    text-align: left;
}
.transition-item:hover {
    border-color: #008060;
    background: #f1f8f5;
}
.transition-target {
    color: #202223;
    font-weight: 700;
}
.transition-common {
    color: #4a4f54;
}
.transition-skills {
    color: #006e52;
}
.transition-open {
    margin-top: 2px;
    color: #006e52;
    font-size: 0.76rem;
    font-weight: 700;
}
.diagram-inspector {
    position: fixed;
    z-index: 40;
    right: 16px;
    bottom: 16px;
    width: min(390px, calc(100vw - 32px));
    max-height: min(460px, calc(100vh - 32px));
    overflow: auto;
    border: 1px solid #dfe3e0;
    border-radius: 10px;
    background: rgba(255, 255, 255, 0.98);
    box-shadow: 0 10px 24px rgba(32, 34, 35, 0.18);
    padding: 11px;
}
.diagram-inspector-header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
}
.diagram-inspector-label {
    color: #6d7175;
    font-size: 0.75rem;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.04em;
}
.diagram-inspector h3 {
    margin-top: 2px;
    color: #202223;
    font-size: 0.92rem;
    font-weight: 700;
}
.diagram-details-button {
    flex: none;
    border: 1px solid #008060;
    border-radius: 7px;
    background: #fff;
    padding: 7px 8px;
    color: #006e52;
    font-size: 0.74rem;
    font-weight: 700;
}
.diagram-details-button:hover {
    background: #e3f1df;
}
.diagram-inspector-actions {
    display: flex;
    align-items: center;
    gap: 8px;
}
.diagram-inspector-close {
    display: grid;
    width: 30px;
    height: 30px;
    place-items: center;
    color: #6d7175;
    font-size: 1.3rem;
    line-height: 1;
}
.diagram-inspector-close:hover {
    color: #202223;
}
.diagram-no-transitions {
    margin-top: 8px;
    color: #616161;
    font-size: 0.8rem;
    line-height: 1.35;
}
.diagram-shell {
    min-width: 0;
    max-width: 100%;
}
.diagram-viewport {
    max-width: 100%;
    overflow: auto;
    padding: 4px 0 12px;
    border-radius: 12px;
    background: #f6f6f7;
}
.diagram-canvas {
    position: relative;
    margin: 0 auto;
}
.diagram-lines {
    position: absolute;
    z-index: 2;
    inset: 0;
    width: 100%;
    height: 100%;
    pointer-events: none;
    overflow: visible;
}
.diagram-line {
    fill: none;
    stroke: #008060;
    stroke-width: 2.5;
    stroke-linecap: round;
    stroke-linejoin: round;
    opacity: 0.82;
    pointer-events: none;
}
.diagram-line-interactive {
    pointer-events: stroke;
    cursor: pointer;
}
.diagram-line-muted {
    opacity: 0.34;
}
.diagram-transition-line {
    stroke-width: 3;
    opacity: 1;
}
.diagram-line-overview {
    stroke-width: 1.5;
    opacity: 0.28;
}
.diagram-line-overview-selected {
    stroke-width: 4;
    opacity: 1;
}
.diagram-line-overview-muted {
    opacity: 0.1;
}
.diagram-line-outgoing {
    stroke: #008060;
}
.diagram-line-incoming {
    stroke: #2c6ecb;
}
.diagram-level-frame {
    position: absolute;
    z-index: 1;
    border: 1px solid #dfe3e0;
    border-radius: 14px;
    background: #ffffff80;
}
.diagram-level-label {
    position: absolute;
    left: 12px;
    z-index: 2;
    display: grid;
    width: 88px;
    color: #6d7175;
    font-size: 0.72rem;
    font-weight: 700;
    line-height: 1.1;
}
.diagram-level-label small {
    margin-top: 4px;
    color: #8c9196;
    font-size: 0.61rem;
    font-weight: 600;
    line-height: 1.15;
}
.diagram-node {
    position: absolute;
    z-index: 3;
    width: 200px;
    height: 120px;
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    gap: 4px;
    padding: 10px;
    border: 1px solid #d2d5d8;
    border-radius: 10px;
    background: #fff;
    box-shadow: 0 2px 5px rgba(0, 0, 0, 0.08);
    color: #202223;
    cursor: pointer;
    transform: translateX(-50%);
    transition:
        transform 0.2s,
        border-color 0.2s,
        box-shadow 0.2s;
}
.diagram-node:hover {
    transform: translateX(-50%) translateY(-3px);
    border-color: #008060;
    box-shadow: 0 6px 14px rgba(0, 128, 96, 0.14);
}
.diagram-node-selected {
    border-color: #008060;
    box-shadow:
        0 0 0 3px rgba(0, 128, 96, 0.16),
        0 6px 14px rgba(0, 128, 96, 0.14);
}
.diagram-node-target {
    border-color: #5c9f83;
    background: #f1f8f5;
}
.diagram-node > span {
    flex-shrink: 0;
}
.diagram-node-title {
    display: flex;
    width: 100%;
    min-height: 2.3em;
    align-items: center;
    justify-content: center;
}
.diagram-node-title-text {
    display: -webkit-box;
    overflow: hidden;
    text-align: center;
    text-overflow: ellipsis;
    font-size: 0.82rem;
    font-weight: 700;
    line-height: 1.15;
    -webkit-box-orient: vertical;
    -webkit-line-clamp: 2;
}
.diagram-node-group {
    color: #6d7175;
    font-size: 0.66rem;
    font-weight: 600;
}
.diagram-node-meta {
    color: #006e52;
    font-size: 0.72rem;
    font-weight: 700;
}
.diagram-node-sample {
    color: #6d7175;
    font-size: 0.67rem;
}
@media (max-width: 640px) {
    .diagram-inspector {
        right: 12px;
        bottom: 12px;
        left: 12px;
        width: auto;
        max-height: min(68vh, 500px);
    }
    .diagram-inspector-header {
        align-items: flex-start;
        flex-direction: column;
    }
    .diagram-inspector-actions {
        width: 100%;
    }
    .diagram-details-button {
        flex: 1;
    }
}
</style>
