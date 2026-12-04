<script>
(function (window) {
    'use strict';
    if (window.CanvasTreeOperations) return;

    const identity = window.CanvasIdentity;
    if (!identity || identity.version !== 1) throw new Error('CanvasIdentity contract is required');

    const clone = value => value === undefined ? undefined : JSON.parse(JSON.stringify(value));
    const structuralKinds = new Set(['section', 'container', 'row', 'column']);
    // Normalize a structural limit to a positive integer; anything else
    // (missing, malformed, non-integer, <= 0) returns null so the
    // CanvasTreeOperations constructor falls through to the next source.
    const positiveInt = (value) => {
        const n = Number(value);
        return Number.isInteger(n) && n > 0 ? n : null;
    };

    class CanvasDocumentState {
        constructor(blocks) {
            this.saved = clone(blocks || []);
            this.pendingOperations = [];
            this.selectedNodeId = null;
            this.tree = blocks || [];
        }
        queue(operation) { this.pendingOperations.push(clone(operation)); }
        // A save acknowledges exactly what it SENT: `savedBlocks` is the
        // request's own snapshot and `sentOperations` the operation objects
        // it carried. Operations queued while the request was in flight stay
        // pending (they describe snapshot → live tree) instead of being
        // discarded as if they had been saved.
        markSavedSnapshot(savedBlocks, sentOperations, liveBlocks) {
            this.saved = clone(savedBlocks || []);
            const sent = new Set(sentOperations || []);
            this.pendingOperations = this.pendingOperations.filter(op => !sent.has(op));
            this.reconcile(liveBlocks);
        }
        select(nodeId, blocks = this.tree) {
            this.tree = blocks || [];
            this.selectedNodeId = identity.reconcileSelection(this.tree, nodeId);
            return this.selectedNodeId;
        }
        reconcile(blocks = this.tree) {
            this.tree = blocks || [];
            this.selectedNodeId = identity.reconcileSelection(this.tree, this.selectedNodeId);
            return this.selectedNodeId;
        }
        path(blocks = this.tree) {
            return this.reconcile(blocks) ? identity.pathForId(this.tree, this.selectedNodeId) : null;
        }
        selectedNode(blocks = this.tree) {
            return this.reconcile(blocks) ? identity.findById(this.tree, this.selectedNodeId) : null;
        }
    }

    class CanvasTreeOperations {
        constructor(schema, options = {}) {
            this.schema = schema || {};
            // Priority: explicit caller options, then the server-rendered
            // canonical limits (window.CANVAS_TREE_LIMITS — the PHP
            // DocumentValidator constants), then the fail-safe literals.
            // The literals exist only for malformed/missing runtime
            // configuration; they are never the primary contract source.
            const limits = (window.CANVAS_TREE_LIMITS && typeof window.CANVAS_TREE_LIMITS === 'object')
                ? window.CANVAS_TREE_LIMITS : {};
            this.maxDepth = positiveInt(options.maxDepth) ?? positiveInt(limits.maxDepth) ?? 12;
            this.maxNodes = positiveInt(options.maxNodes) ?? positiveInt(limits.maxNodes) ?? 5000;
        }
        kind(node) {
            const explicit = ['section', 'container', 'row', 'column'].includes(node?.type) ? node.type : null;
            if (explicit) return explicit;
            return this.schema[node?.type]?.is_container || Array.isArray(node?.children) ? 'container' : 'widget';
        }
        capabilities(node) {
            const editor = this.schema[node?.type]?.editor || {};
            const kind = this.kind(node);
            const locked = !!editor.lockedStructure;
            return {
                canHaveChildren: structuralKinds.has(kind) && !locked,
                canMove: !locked,
                canDelete: !locked,
                canDuplicate: !locked,
                allowedParentKinds: Array.isArray(editor.allowedParentKinds) ? editor.allowedParentKinds : null,
                allowedChildKinds: Array.isArray(editor.allowedChildKinds) ? editor.allowedChildKinds : null,
                maxChildren: Number.isInteger(editor.maxChildren) && editor.maxChildren > 0 ? editor.maxChildren : null,
                lockedStructure: locked,
            };
        }
        find(blocks, id, parent = null, parentId = 'page', depth = 1) {
            const entry = identity.entryForId(blocks, id);
            if (!entry) return null;
            const resolvedParent = entry.parentId === identity.ROOT_ID ? null : identity.findById(blocks, entry.parentId);
            const siblings = resolvedParent ? (resolvedParent.children || []) : blocks;
            return {
                node: entry.node,
                siblings,
                index: entry.path[entry.path.length - 1],
                parent: resolvedParent,
                parentId: entry.parentId,
                depth: entry.depth + 1,
            };
        }
        parent(blocks, id) {
            if (id === 'page') return { node: { id: 'page', type: 'page' }, children: blocks, depth: 0, kind: 'page' };
            const found = this.find(blocks, id);
            if (!found) return null;
            const kind = this.kind(found.node);
            return { node: found.node, children: Array.isArray(found.node.children) ? found.node.children : [], depth: found.depth, kind };
        }
        contains(node, id) {
            if (node.id === id) return true;
            return (node.children || []).some(child => this.contains(child, id));
        }
        hasLockedAncestor(blocks, id) {
            const walk = (nodes, inherited) => {
                for (const node of nodes) {
                    const locked = inherited || this.capabilities(node).lockedStructure;
                    if (node.id === id) return locked;
                    const child = walk(node.children || [], locked);
                    if (child !== null) return child;
                }
                return null;
            };
            return walk(blocks, false) === true;
        }
        count(node) { return 1 + (node.children || []).reduce((sum, child) => sum + this.count(child), 0); }
        depth(node) { return (node.children || []).reduce((max, child) => Math.max(max, 1 + this.depth(child)), 0); }
        assertPlacement(blocks, node, targetParentId, targetIndex, sameParent = false) {
            const target = this.parent(blocks, targetParentId);
            if (!target) throw new Error('invalid-parent');
            if (this.hasLockedAncestor(blocks, targetParentId)) throw new Error('locked-structure');
            const parentCaps = targetParentId === 'page'
                ? { canHaveChildren: true, allowedChildKinds: ['section', 'container', 'row', 'column', 'widget'], maxChildren: null }
                : this.capabilities(target.node);
            const childKind = this.kind(node);
            if (!parentCaps.canHaveChildren) throw new Error('invalid-parent-capability');
            if (parentCaps.allowedChildKinds && !parentCaps.allowedChildKinds.includes(childKind)) throw new Error('invalid-child-capability');
            const childCaps = this.capabilities(node);
            if (childCaps.allowedParentKinds && !childCaps.allowedParentKinds.includes(target.kind)) throw new Error('invalid-parent-kind');
            if (!Number.isInteger(targetIndex) || targetIndex < 0 || targetIndex > target.children.length) throw new Error('invalid-index');
            if (!sameParent && parentCaps.maxChildren && target.children.length >= parentCaps.maxChildren) throw new Error('max-children');
            if (target.depth + 1 + this.depth(node) > this.maxDepth) throw new Error('max-depth');
            const total = blocks.reduce((sum, child) => sum + this.count(child), 0);
            if (!this.find(blocks, node.id) && total + this.count(node) > this.maxNodes) throw new Error('max-nodes');
            return target;
        }
        insertNode(blocks, node, targetParentId = 'page', targetIndex = null) {
            if (!node || typeof node.id !== 'string' || this.find(blocks, node.id)) throw new Error('duplicate-or-invalid-id');
            const target = this.parent(blocks, targetParentId);
            const index = targetIndex == null ? (target?.children.length ?? 0) : targetIndex;
            this.assertPlacement(blocks, node, targetParentId, index, false);
            if (targetParentId !== 'page' && !Array.isArray(target.node.children)) target.node.children = target.children;
            target.children.splice(index, 0, node);
            return { operation: 'insert', node_id: node.id, target_parent_id: targetParentId, target_index: index, node: clone(node) };
        }
        moveNode(blocks, nodeId, targetParentId = 'page', targetIndex = 0) {
            const source = this.find(blocks, nodeId);
            if (!source) throw new Error('invalid-node');
            if (!this.capabilities(source.node).canMove || this.hasLockedAncestor(blocks, nodeId)) throw new Error('locked-structure');
            if (nodeId === targetParentId || this.contains(source.node, targetParentId)) throw new Error('cycle');
            const sameParent = source.parentId === targetParentId;
            const target = this.assertPlacement(blocks, source.node, targetParentId, targetIndex, sameParent);
            const before = { parentId: source.parentId, index: source.index };
            const requestedIndex = targetIndex;
            const [node] = source.siblings.splice(source.index, 1);
            if (sameParent && source.index < targetIndex) targetIndex--;
            const refreshedTarget = this.parent(blocks, targetParentId);
            if (targetParentId !== 'page' && !Array.isArray(refreshedTarget.node.children)) refreshedTarget.node.children = refreshedTarget.children;
            refreshedTarget.children.splice(targetIndex, 0, node);
            return { operation: 'move', node_id: nodeId, target_parent_id: targetParentId, target_index: requestedIndex, final_index: targetIndex, before };
        }
        deleteNode(blocks, nodeId) {
            const source = this.find(blocks, nodeId);
            if (!source) throw new Error('invalid-node');
            if (!this.capabilities(source.node).canDelete || this.hasLockedAncestor(blocks, nodeId)) throw new Error('locked-structure');
            const [node] = source.siblings.splice(source.index, 1);
            return { operation: 'delete', node_id: nodeId, before: { parentId: source.parentId, index: source.index, node: clone(node) } };
        }
        duplicateNode(blocks, nodeId, targetParentId = null, targetIndex = null, idFactory = null) {
            const source = this.find(blocks, nodeId);
            if (!source) throw new Error('invalid-node');
            if (!this.capabilities(source.node).canDuplicate || this.hasLockedAncestor(blocks, nodeId)) throw new Error('locked-structure');
            const fresh = idFactory || (() => 'blk_' + Date.now().toString(36) + '_' + Math.random().toString(36).slice(2, 8));
            const renew = node => {
                const copy = clone(node);
                copy.id = fresh();
                if (Array.isArray(copy.children)) copy.children = copy.children.map(renew);
                return copy;
            };
            const copy = renew(source.node);
            const parentId = targetParentId || source.parentId;
            const index = targetIndex == null ? source.index + 1 : targetIndex;
            this.assertPlacement(blocks, copy, parentId, index, false);
            const target = this.parent(blocks, parentId);
            if (parentId !== 'page' && !Array.isArray(target.node.children)) target.node.children = target.children;
            target.children.splice(index, 0, copy);
            return { operation: 'duplicate', node_id: nodeId, target_parent_id: parentId, target_index: index, node: clone(copy), duplicate_id: copy.id };
        }
    }

    class CanvasHistory {
        constructor(apply, limit = 100) { this.apply = apply; this.limit = limit; this.undoStack = []; this.redoStack = []; }
        record(entry) {
            const now = Date.now();
            const previous = this.undoStack[this.undoStack.length - 1];
            // A writer may ask for a wider merge window than the default 700ms
            // (Inspector column-width typing, whose input debounce alone can
            // outlast a short pause). Everything else keeps the old window.
            const windowMs = Number.isFinite(entry.coalesceWindow) ? entry.coalesceWindow : 700;
            if (entry.coalesceKey && previous?.coalesceKey === entry.coalesceKey && now - previous.timestamp < windowMs) {
                previous.after = clone(entry.after); previous.timestamp = now; previous.selectionAfter = entry.selectionAfter;
            } else {
                this.undoStack.push({ ...entry, before: clone(entry.before), after: clone(entry.after), timestamp: now });
                if (this.undoStack.length > this.limit) this.undoStack.shift();
            }
            this.redoStack = [];
        }
        get canUndo() { return this.undoStack.length > 0; }
        get canRedo() { return this.redoStack.length > 0; }
        undo() { const entry = this.undoStack.pop(); if (!entry) return null; this.apply(entry, 'before'); this.redoStack.push(entry); return entry; }
        redo() { const entry = this.redoStack.pop(); if (!entry) return null; this.apply(entry, 'after'); this.undoStack.push(entry); return entry; }
        recent(limit = 10) { return this.undoStack.slice(-limit).reverse(); }
        clear() { this.undoStack = []; this.redoStack = []; }
    }

    // Single serial save lane for one Canvas editor: at most one save request
    // is on the wire; a request made while one is in flight is satisfied by
    // exactly one follow-up run that starts after it and captures the state
    // at THAT moment — so every caller's edits are covered, no two requests
    // ever replay the same operation log, and bursts coalesce into one save.
    // `run` performs one save and resolves to its result; a rejected run does
    // not stall the lane.
    class CanvasSaveQueue {
        constructor(run) { this.run = run; this.active = null; this.next = null; }
        get busy() { return this.active !== null || this.next !== null; }
        get waiting() { return this.next !== null; }
        request() {
            if (this.next) return this.next;
            if (!this.active) return this.start();
            const settled = () => {};
            this.next = this.active.then(settled, settled).then(() => {
                this.next = null;
                return this.start();
            });
            return this.next;
        }
        start() {
            const run = Promise.resolve().then(() => this.run());
            this.active = run;
            const clear = () => { if (this.active === run) this.active = null; };
            run.then(clear, clear);
            return run;
        }
    }

    // Phase 0.2b: pure addressing for nested repeater values. A list path is
    // [index, fieldKey, index, fieldKey, …] below a prop's root list, read
    // against the prop's own schema definition. Nothing is mutated: every
    // write returns a new root list in which only the ancestors on the path
    // are copied, so sibling items, unknown keys and other branches keep
    // their identity. Legacy scalar items (["a", "b"]) are presented as
    // {firstField: value} — the shape renderers already accept for them.
    class CanvasListPath {
        static parse(raw) {
            if (Array.isArray(raw)) return raw;
            if (raw instanceof Map) return Array.from(raw.values());
            if (raw instanceof Set) return Array.from(raw);
            if (typeof raw === 'string') {
                if (raw.trim() === '') return [];
                try {
                    const parsed = JSON.parse(raw);
                    return Array.isArray(parsed) ? parsed : (parsed && typeof parsed === 'object' ? Object.values(parsed) : []);
                } catch (_) {
                    return [];
                }
            }
            // A PHP associative array serialises to a JSON object; its values
            // are still the list, in stored order.
            if (raw && typeof raw === 'object') return Object.values(raw);
            return [];
        }
        static adopt(items, def) {
            const fields = def?.fields && typeof def.fields === 'object' ? def.fields : {};
            const key = Object.keys(fields)[0];
            // Shape only: a scalar becomes {firstField: value}, anything else
            // non-object becomes {}. Object items keep their identity, because
            // the write path relies on untouched siblings surviving unchanged.
            return items.map(it => {
                if (typeof it === 'string' || typeof it === 'number') return key ? { [key]: it } : {};
                if (!it || typeof it !== 'object' || Array.isArray(it)) return {};
                return it;
            });
        }
        // Read-side completion: every schema field the item does not carry gets
        // its default, so no Inspector control reads `undefined`. An item that
        // already carries all of them is returned as-is (identity preserved).
        static fillDefaults(items, def) {
            const fields = def?.fields && typeof def.fields === 'object' ? def.fields : {};
            return items.map(it => {
                if (!it || typeof it !== 'object' || Array.isArray(it)) return it;
                const missing = Object.entries(fields).filter(([field]) => it[field] === undefined);
                if (missing.length === 0) return it;
                const out = { ...it };
                missing.forEach(([field, fieldDef]) => { out[field] = fieldDef?.default ?? ''; });
                return out;
            });
        }
        static isItem(value) {
            return value !== null && typeof value === 'object' && !Array.isArray(value);
        }
        static defAt(rootDef, path) {
            let def = rootDef;
            for (let i = 1; i < path.length; i += 2) def = def?.fields?.[path[i]];
            return def ?? null;
        }
        static itemsAt(rootValue, rootDef, path) {
            let items = CanvasListPath.adopt(CanvasListPath.parse(rootValue), rootDef);
            let def = rootDef;
            for (let i = 0; i < path.length; i += 2) {
                const item = items[path[i]];
                if (!CanvasListPath.isItem(item)) return [];
                def = def?.fields?.[path[i + 1]];
                items = CanvasListPath.adopt(CanvasListPath.parse(item[path[i + 1]]), def);
            }
            return items;
        }
        // The new root list with the list at `path` replaced by `items`, or
        // null when the path no longer addresses an item (a stale index).
        static replaceAt(rootValue, rootDef, path, items) {
            if (path.length === 0) return items;
            const root = CanvasListPath.itemsAt(rootValue, rootDef, []).slice();
            const [index, key, ...rest] = path;
            if (!CanvasListPath.isItem(root[index])) return null;
            const childDef = rootDef?.fields?.[key];
            const child = CanvasListPath.replaceAt(root[index][key], childDef, rest, items);
            if (child === null) return null;
            root[index] = { ...root[index], [key]: childDef?.storage === 'json' ? JSON.stringify(child) : child };
            return root;
        }
        // Deep copy in which every item that carries an `_id` (or a legacy
        // `_uid`) gets a fresh value for each identity key it already uses, so
        // a duplicated parent never shares nested identities. Both keys are
        // refreshed together when present because the tenant editor keys x-for
        // off `_uid` while the SaaS editor keys off `_id`; a copy that kept
        // either one stale produced duplicate x-for keys and tore the Content
        // tab down. A legacy item with no identity is left without one.
        static cloneWithFreshIds(value, newId) {
            if (Array.isArray(value)) return value.map(v => CanvasListPath.cloneWithFreshIds(v, newId));
            if (!CanvasListPath.isItem(value)) return value;
            const copy = {};
            for (const [k, v] of Object.entries(value)) copy[k] = CanvasListPath.cloneWithFreshIds(v, newId);
            if (typeof copy._id === 'string' || typeof copy._uid === 'string') {
                const id = newId();
                if (typeof copy._id === 'string') copy._id = id;
                if (typeof copy._uid === 'string') copy._uid = id;
            }
            return copy;
        }
    }

    class CanvasNavigator {
        flatten(blocks, expanded = {}, depth = 0, result = []) {
            const flat = identity.flatten(blocks);
            const visible = flat.filter(entry => {
                for (let level = 1; level < entry.path.length; level++) {
                    const ancestor = identity.nodeAtPath(blocks, entry.path.slice(0, level));
                    if (ancestor && expanded[ancestor.id] === false) return false;
                }
                return true;
            }).map(entry => ({
                block: entry.node,
                id: entry.id,
                parentId: entry.parentId,
                depth: entry.depth + depth,
                path: [...entry.path],
            }));
            result.push(...visible);
            return result;
        }
        label(block, labels) {
            // Phase 2C (GLM correction): only label/name are identity-ish
            // custom labels. Codex's version also folded props.title in,
            // which changed the accepted Navigator text contract (content
            // titles like a gallery's heading must not prefix the tree
            // label — the e2e suite pins the bare type label).
            const custom = block?.props?.label || block?.props?.name;
            return custom ? `${labels[block.type] || block.type}: ${custom}` : (labels[block.type] || block.type);
        }
    }

    class CanvasDragDrop {
        static resolve(rect, x, y, direction, canNest, horizontal = false) {
            if (canNest && x > rect.left + rect.width * .22 && x < rect.right - rect.width * .22 && y > rect.top + rect.height * .22 && y < rect.bottom - rect.height * .22) return 'inside';
            if (horizontal) {
                const first = direction === 'rtl' ? x > rect.left + rect.width / 2 : x < rect.left + rect.width / 2;
                return first ? 'before' : 'after';
            }
            return y < rect.top + rect.height / 2 ? 'before' : 'after';
        }
    }

    window.CanvasDocumentState = CanvasDocumentState;
    window.CanvasTreeOperations = CanvasTreeOperations;
    window.CanvasHistory = CanvasHistory;
    window.CanvasSaveQueue = CanvasSaveQueue;
    window.CanvasListPath = CanvasListPath;
    window.CanvasNavigator = CanvasNavigator;
    window.CanvasDragDrop = CanvasDragDrop;
}(window));
</script>
