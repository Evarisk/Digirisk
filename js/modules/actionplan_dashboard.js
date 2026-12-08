/**
 * Action plan — dashboard view: tooltip of the due dates chart, and the widgets each user moves, resizes, removes and
 * adds again on a grid that never keeps a void
 *
 * The grid has twelve columns and rows of 40 px. Each widget has its place and size (x, y, w, h) and the column and
 * size the user chose (px, pw, ph): a widget stretched to fill a room takes its chosen size back when the room is
 * taken again, so the sizes never ratchet up.
 *
 * @memberof digiriskdolibarr
 */
window.digiriskdolibarr.actionplanDashboard = {};

/**
 * Columns, row height and gap of the grid, as the board of _page-actionplan-dashboard.scss draws them
 */
window.digiriskdolibarr.actionplanDashboard.COLS = 12;
window.digiriskdolibarr.actionplanDashboard.ROW  = 40;
window.digiriskdolibarr.actionplanDashboard.GAP  = 16;

/**
 * State of the board: widgets, layouts and the gesture in progress
 */
window.digiriskdolibarr.actionplanDashboard.state = null;

/**
 * Init — auto-called by saturne.js on document.ready
 */
window.digiriskdolibarr.actionplanDashboard.init = function() {
    if (!$('.actionplan-dashboard').length) {
        return;
    }
    window.digiriskdolibarr.actionplanDashboard.event();
    window.digiriskdolibarr.actionplanDashboard.load();
};

/**
 * Register delegated events
 */
window.digiriskdolibarr.actionplanDashboard.event = function() {
    var self = window.digiriskdolibarr.actionplanDashboard;

    $(document).on('mouseenter', '.apd-chart__hit', self.showTooltip);
    $(document).on('mouseleave', '.apd-chart__hit', self.hideTooltip);
    $(document).on('click', '.apd-edit-start', self.startEdit);
    $(document).on('click', '.apd-edit-cancel', self.cancelEdit);
    $(document).on('click', '.apd-edit-reset', self.resetLayout);
    $(document).on('click', '.apd-edit-origin', self.originLayout);
    $(document).on('click', '.apd-edit-save', self.saveLayout);
    $(document).on('click', '.apd-edit-add', self.openDrawer);
    $(document).on('click', '.apd-drawer-veil, .apd-drawer__close', self.closeDrawer);
    $(document).on('click', '.apd-drawer__add', self.addWidget);
    $(document).on('click', '.apd-widget__remove', self.removeWidget);
    $(document).on('pointerdown', '.actionplan-dashboard--editing .apd-widget', self.startGesture);
    $(document).on('pointermove', self.moveGesture);
    $(document).on('pointerup pointercancel', self.endGesture);
};

/**
 * Read the widgets and the stored layouts, build the original layout from the content, then place the widgets
 *
 * @return {void}
 */
window.digiriskdolibarr.actionplanDashboard.load = function() {
    var self       = window.digiriskdolibarr.actionplanDashboard;
    var $dashboard = $('.actionplan-dashboard');
    var state      = {
        $dashboard: $dashboard,
        $board: $dashboard.find('.apd-board'),
        ids: [],
        catalog: {},
        natural: {},
        origin: [],
        entity: null,
        layout: [],
        saved: [],
        base: 'origin',
        savedBase: 'origin',
        gesture: null
    };

    state.$board.find('.apd-widget').each(function() {
        var $widget = $(this);
        var id      = $widget.data('widget');
        state.ids.push(id);
        state.catalog[id] = {
            w: parseInt($widget.data('w'), 10),
            minW: parseInt($widget.data('min-w'), 10),
            minH: parseInt($widget.data('min-h'), 10)
        };
    });
    self.state = state;

    self.measure();
    state.entity = self.fromStored($dashboard.data('default-layout'));

    // The layout of the user, else the one of the entity, else the original one
    var user = self.fromStored($dashboard.data('user-layout'));
    if (user) {
        state.layout = user;
        state.base   = 'user';
    } else if (state.entity) {
        state.layout = self.clone(state.entity);
        state.base   = 'entity';
    } else {
        state.layout = self.clone(state.origin);
        state.base   = 'origin';
    }

    self.render();
    $dashboard.addClass('actionplan-dashboard--ready');
};

/* ===== Layouts ===== */

/**
 * Copy a layout
 *
 * @param  {Array} layout Widgets
 * @return {Array}        Copy of the widgets
 */
window.digiriskdolibarr.actionplanDashboard.clone = function(layout) {
    return layout.map(function(item) {
        return {id: item.id, x: item.x, y: item.y, w: item.w, h: item.h, px: item.px, pw: item.pw, ph: item.ph};
    });
};

/**
 * Find a widget of a layout
 *
 * @param  {Array}       layout Widgets
 * @param  {string}      id     Widget
 * @return {Object|null}        The widget, null when it is not on the layout
 */
window.digiriskdolibarr.actionplanDashboard.itemOf = function(layout, id) {
    for (var i = 0; i < layout.length; i++) {
        if (layout[i].id === id) {
            return layout[i];
        }
    }
    return null;
};

/**
 * A widget put at the bottom of a layout, at its default width and the height of its content
 *
 * @param  {Array}  layout Widgets
 * @param  {string} id     Widget
 * @return {Object}        The new widget
 */
window.digiriskdolibarr.actionplanDashboard.newItem = function(layout, id) {
    var self  = window.digiriskdolibarr.actionplanDashboard;
    var width = self.state.catalog[id].w;
    var h     = self.state.natural[id];

    return {id: id, x: 0, y: self.bottomOf(layout), w: width, h: h, px: 0, pw: width, ph: h};
};

/**
 * Turn a stored layout into widgets
 *
 * A widget the stored layout neither places nor removes, one a later version brings for instance, comes at the bottom.
 * A layout that would leave a void or an overlap, after a change of the widgets, is settled again.
 *
 * @param  {Object|null} stored Layout from ActionPlanDashboard::readLayout(): items as "id.x.y.w.h.px.pw.ph", removed
 * @return {Array|null}         Widgets, null without a stored layout
 */
window.digiriskdolibarr.actionplanDashboard.fromStored = function(stored) {
    var self  = window.digiriskdolibarr.actionplanDashboard;
    var state = self.state;

    if (!stored || !$.isArray(stored.items)) {
        return null;
    }

    var layout = [];
    stored.items.forEach(function(text) {
        var values = String(text).split('.');
        var id     = values.shift();
        if (state.catalog[id] && !self.itemOf(layout, id)) {
            values = values.map(Number);
            layout.push({id: id, x: values[0], y: values[1], w: values[2], h: values[3], px: values[4], pw: values[5], ph: values[6]});
        }
    });

    var removed = $.isArray(stored.removed) ? stored.removed : [];
    state.ids.forEach(function(id) {
        if (!self.itemOf(layout, id) && removed.indexOf(id) < 0) {
            layout.push(self.newItem(layout, id));
        }
    });

    if (self.overlaps(layout) || self.firstHole(layout)) {
        self.settle(layout);
    }
    return layout;
};

/**
 * Turn widgets into the layout the page stores
 *
 * @param  {Array}  layout Widgets
 * @return {Object}        items as "id.x.y.w.h.px.pw.ph", removed
 */
window.digiriskdolibarr.actionplanDashboard.toStored = function(layout) {
    var self = window.digiriskdolibarr.actionplanDashboard;

    return {
        items: layout.map(function(item) {
            return [item.id, item.x, item.y, item.w, item.h, item.px, item.pw, item.ph].join('.');
        }),
        removed: self.state.ids.filter(function(id) {
            return !self.itemOf(layout, id);
        })
    };
};

/**
 * Build the original layout: the widgets at their default width, line after line, each line as high as its tallest
 * content, then settled so nothing is left empty
 *
 * @return {void}
 */
window.digiriskdolibarr.actionplanDashboard.measure = function() {
    var self    = window.digiriskdolibarr.actionplanDashboard;
    var state   = self.state;
    var $board  = state.$board;
    var x       = 0;
    var y       = 0;
    var lines   = {};

    $board.addClass('apd-board--measuring');
    state.origin = state.ids.map(function(id) {
        var width = state.catalog[id].w;
        if (x + width > self.COLS) {
            x  = 0;
            y += 100;
        }
        var item = {id: id, x: x, y: y, w: width, h: 1, px: x, pw: width, ph: 1};
        x += width;
        self.$widget(id).prop('hidden', false).css({gridColumn: 'span ' + width, gridRow: 'auto'});
        return item;
    });
    state.origin.forEach(function(item) {
        var content       = self.$widget(item.id).find('.apd-widget__body > *').get(0);
        state.natural[item.id] = Math.max(state.catalog[item.id].minH, Math.ceil((content.scrollHeight + 2 + self.GAP) / (self.ROW + self.GAP)));
        (lines[item.y] = lines[item.y] || []).push(item);
    });
    $board.removeClass('apd-board--measuring');

    $.each(lines, function(key, line) {
        var h = Math.max.apply(null, line.map(function(item) {
            return state.natural[item.id];
        }));
        line.forEach(function(item) {
            item.h  = h;
            item.ph = h;
        });
    });
    self.settle(state.origin);
};

/* ===== Placement: collisions, widgets moved up, rooms filled ===== */

/**
 * Whether two widgets share a cell
 *
 * @param  {Object}  a Widget
 * @param  {Object}  b Widget
 * @return {boolean}
 */
window.digiriskdolibarr.actionplanDashboard.collides = function(a, b) {
    return a !== b && a.x < b.x + b.w && a.x + a.w > b.x && a.y < b.y + b.h && a.y + a.h > b.y;
};

/**
 * First widget of a list sharing a cell with a box
 *
 * @param  {Array}       list Widgets
 * @param  {Object}      box  x, y, w, h
 * @return {Object|null}
 */
window.digiriskdolibarr.actionplanDashboard.firstCollision = function(list, box) {
    for (var i = 0; i < list.length; i++) {
        if (window.digiriskdolibarr.actionplanDashboard.collides(list[i], box)) {
            return list[i];
        }
    }
    return null;
};

/**
 * Whether two widgets of a layout share a cell
 *
 * @param  {Array}   layout Widgets
 * @return {boolean}
 */
window.digiriskdolibarr.actionplanDashboard.overlaps = function(layout) {
    var self = window.digiriskdolibarr.actionplanDashboard;

    return layout.some(function(item) {
        return self.firstCollision(layout, item) !== null;
    });
};

/**
 * Bottom row of a layout
 *
 * @param  {Array}  layout Widgets
 * @return {number}
 */
window.digiriskdolibarr.actionplanDashboard.bottomOf = function(layout) {
    return layout.reduce(function(bottom, item) {
        return Math.max(bottom, item.y + item.h);
    }, 0);
};

/**
 * Widget covering a cell
 *
 * @param  {Array}       layout Widgets
 * @param  {number}      x      Column
 * @param  {number}      y      Row
 * @return {Object|null}
 */
window.digiriskdolibarr.actionplanDashboard.itemAt = function(layout, x, y) {
    for (var i = 0; i < layout.length; i++) {
        var item = layout[i];
        if (x >= item.x && x < item.x + item.w && y >= item.y && y < item.y + item.h) {
            return item;
        }
    }
    return null;
};

/**
 * First empty cell above the bottom of a layout, read line after line
 *
 * @param  {Array}       layout Widgets
 * @return {Object|null}        x, y of the cell, null without a void
 */
window.digiriskdolibarr.actionplanDashboard.firstHole = function(layout) {
    var self   = window.digiriskdolibarr.actionplanDashboard;
    var bottom = self.bottomOf(layout);

    for (var y = 0; y < bottom; y++) {
        for (var x = 0; x < self.COLS; x++) {
            if (!self.itemAt(layout, x, y)) {
                return {x: x, y: y};
            }
        }
    }
    return null;
};

/**
 * Move every widget up while it touches nothing, and down below what it overlaps; the held widget stays where it is
 *
 * @param  {Array}       layout Widgets
 * @param  {Object|null} held   Widget under the pointer
 * @return {void}
 */
window.digiriskdolibarr.actionplanDashboard.compact = function(layout, held) {
    var self   = window.digiriskdolibarr.actionplanDashboard;
    var placed = held ? [held] : [];

    layout.slice().sort(function(a, b) {
        return a.y - b.y || a.x - b.x;
    }).forEach(function(item) {
        if (item === held) {
            return;
        }
        while (item.y > 0 && !self.firstCollision(placed, {x: item.x, y: item.y - 1, w: item.w, h: item.h})) {
            item.y--;
        }
        var hit = self.firstCollision(placed, item);
        while (hit) {
            item.y = hit.y + hit.h;
            hit    = self.firstCollision(placed, item);
        }
        placed.push(item);
    });
};

/**
 * Stretch the neighbours of every free room over it: the widget on its left to the right, the one on its right to the
 * left, the one above down to the bottom of the board, which stays straight, and the one below up
 *
 * @param  {Array}       layout Widgets
 * @param  {Object|null} held   Widget under the pointer, which keeps its size
 * @return {void}
 */
window.digiriskdolibarr.actionplanDashboard.stretch = function(layout, held) {
    var self    = window.digiriskdolibarr.actionplanDashboard;
    var free    = function(x, y, w, h) {
        return !self.firstCollision(layout, {x: x, y: y, w: w, h: h});
    };
    var changed = true;
    var guard   = 30;

    while (changed && guard--) {
        changed = false;
        var bottom = self.bottomOf(layout);
        layout.slice().sort(function(a, b) {
            return b.x - a.x;
        }).forEach(function(item) {
            while (item !== held && item.x + item.w < self.COLS && free(item.x + item.w, item.y, 1, item.h)) {
                item.w++;
                changed = true;
            }
        });
        layout.slice().sort(function(a, b) {
            return a.x - b.x;
        }).forEach(function(item) {
            while (item !== held && item.x > 0 && free(item.x - 1, item.y, 1, item.h)) {
                item.x--;
                item.w++;
                changed = true;
            }
        });
        layout.slice().sort(function(a, b) {
            return b.y - a.y;
        }).forEach(function(item) {
            while (item !== held && item.y + item.h < bottom && free(item.x, item.y + item.h, item.w, 1)) {
                item.h++;
                changed = true;
            }
        });
        layout.slice().sort(function(a, b) {
            return a.y - b.y;
        }).forEach(function(item) {
            while (item !== held && item.y > 0 && free(item.x, item.y - 1, item.w, 1)) {
                item.y--;
                item.h++;
                changed = true;
            }
        });
    }
};

/**
 * Leave no void: the neighbours stretch, and a room stuck between widgets none of them fills alone makes the widget
 * above it one row taller, pushing down what is below, until nothing is left empty
 *
 * @param  {Array}       layout Widgets
 * @param  {Object|null} held   Widget under the pointer
 * @return {void}
 */
window.digiriskdolibarr.actionplanDashboard.fill = function(layout, held) {
    var self = window.digiriskdolibarr.actionplanDashboard;

    self.stretch(layout, held);
    for (var pass = 0; pass < 40; pass++) {
        var hole = self.firstHole(layout);
        if (!hole) {
            break;
        }
        var grow = self.itemAt(layout, hole.x, hole.y - 1);
        if (grow && grow !== held) {
            grow.h++;
        } else {
            grow = self.itemAt(layout, hole.x - 1, hole.y) || self.itemAt(layout, hole.x + 1, hole.y);
            if (!grow || grow === held) {
                break;
            }
            if (grow.x > hole.x) {
                grow.x--;
            }
            grow.w++;
        }
        self.compact(layout, held || grow);
        self.stretch(layout, held);
    }
};

/**
 * Every widget but the held one goes back to the column and size its user chose, all move up, then the rooms are filled
 *
 * @param  {Array}       layout Widgets
 * @param  {Object|null} held   Widget under the pointer
 * @return {void}
 */
window.digiriskdolibarr.actionplanDashboard.settle = function(layout, held) {
    var self = window.digiriskdolibarr.actionplanDashboard;

    layout.forEach(function(item) {
        if (item !== held) {
            item.x = item.px;
            item.w = item.pw;
            item.h = item.ph;
        }
    });
    self.compact(layout, held);
    self.fill(layout, held);
};

/* ===== Display ===== */

/**
 * Box of a widget
 *
 * @param  {string} id Widget
 * @return {jQuery}
 */
window.digiriskdolibarr.actionplanDashboard.$widget = function(id) {
    return window.digiriskdolibarr.actionplanDashboard.state.$board.find('.apd-widget[data-widget="' + id + '"]');
};

/**
 * Put a widget box on its cells
 *
 * @param  {jQuery} $widget Box of the widget
 * @param  {Object} item    Widget
 * @return {void}
 */
window.digiriskdolibarr.actionplanDashboard.place = function($widget, item) {
    $widget.css({gridColumn: (item.x + 1) + ' / span ' + item.w, gridRow: (item.y + 1) + ' / span ' + item.h});
};

/**
 * Show the layout: the widgets on their cells, the removed ones hidden, the boxes in reading order, as a narrow
 * screen stacks them
 *
 * @return {void}
 */
window.digiriskdolibarr.actionplanDashboard.render = function() {
    var self  = window.digiriskdolibarr.actionplanDashboard;
    var state = self.state;

    state.ids.forEach(function(id) {
        var item = self.itemOf(state.layout, id);
        self.$widget(id).prop('hidden', !item);
        if (item) {
            self.place(self.$widget(id), item);
        }
    });
    state.layout.slice().sort(function(a, b) {
        return a.y - b.y || a.x - b.x;
    }).forEach(function(item) {
        state.$board.append(self.$widget(item.id));
    });
    self.updateMissing();
};

/**
 * Slide the widgets to their new cells instead of jumping there
 *
 * @param  {string|null} skip Widget left as it is, the resized one
 * @return {void}
 */
window.digiriskdolibarr.actionplanDashboard.apply = function(skip) {
    var self   = window.digiriskdolibarr.actionplanDashboard;
    var state  = self.state;
    var before = {};

    state.layout.forEach(function(item) {
        before[item.id] = self.$widget(item.id).get(0).getBoundingClientRect();
    });
    state.layout.forEach(function(item) {
        self.place(self.$widget(item.id), item);
    });
    state.layout.forEach(function(item) {
        var element = self.$widget(item.id).get(0);
        var from    = before[item.id];
        var to      = element.getBoundingClientRect();
        if (item.id === skip || !to.width || !to.height) {
            return;
        }
        if (from.left !== to.left || from.top !== to.top || from.width !== to.width || from.height !== to.height) {
            $(element).css({
                transition: 'none',
                transformOrigin: '0 0',
                transform: 'translate(' + (from.left - to.left) + 'px,' + (from.top - to.top) + 'px) scale(' + (from.width / to.width) + ',' + (from.height / to.height) + ')'
            });
            requestAnimationFrame(function() {
                $(element).css({transition: 'transform .2s ease', transform: ''});
            });
        }
    });
};

/**
 * Count the widgets to add, list them in the drawer and tell when the board is empty
 *
 * @return {void}
 */
window.digiriskdolibarr.actionplanDashboard.updateMissing = function() {
    var self    = window.digiriskdolibarr.actionplanDashboard;
    var state   = self.state;
    var missing = 0;

    state.$dashboard.find('.apd-drawer__item').each(function() {
        var onBoard = !!self.itemOf(state.layout, $(this).data('widget'));
        $(this).prop('hidden', onBoard);
        missing += onBoard ? 0 : 1;
    });
    state.$dashboard.find('.apd-edit-add__count').text(missing || '');
    state.$dashboard.find('.apd-drawer__empty').prop('hidden', missing > 0);
    state.$dashboard.find('.apd-edit-origin').prop('hidden', !state.entity);
    state.$dashboard.toggleClass('actionplan-dashboard--empty', !state.layout.length);
};

/* ===== Edit mode ===== */

/**
 * Enter the edit mode, the layout shown is kept to be put back by "Cancel"
 *
 * @return {void}
 */
window.digiriskdolibarr.actionplanDashboard.startEdit = function() {
    var self  = window.digiriskdolibarr.actionplanDashboard;
    var state = self.state;

    state.saved     = self.clone(state.layout);
    state.savedBase = state.base;
    state.$dashboard.addClass('actionplan-dashboard--editing');
    $('.apd-edit-start').prop('hidden', true);
    self.updateMissing();
};

/**
 * Leave the edit mode
 *
 * @return {void}
 */
window.digiriskdolibarr.actionplanDashboard.stopEdit = function() {
    var self = window.digiriskdolibarr.actionplanDashboard;

    self.closeDrawer();
    self.state.$dashboard.removeClass('actionplan-dashboard--editing');
    $('.apd-edit-start').prop('hidden', false);
    self.render();
};

/**
 * Put back the layout shown before the edit mode
 *
 * @return {void}
 */
window.digiriskdolibarr.actionplanDashboard.cancelEdit = function() {
    var self  = window.digiriskdolibarr.actionplanDashboard;
    var state = self.state;

    state.layout = self.clone(state.saved);
    state.base   = state.savedBase;
    self.stopEdit();
};

/**
 * Show the default layout: the one of the entity, else the original one; saved, it follows the entity again
 *
 * @return {void}
 */
window.digiriskdolibarr.actionplanDashboard.resetLayout = function() {
    var self  = window.digiriskdolibarr.actionplanDashboard;
    var state = self.state;

    state.layout = self.clone(state.entity || state.origin);
    state.base   = state.entity ? 'entity' : 'origin';
    self.render();
};

/**
 * Show the original layout, the one the page builds, to save it for all instead of the layout of the entity
 *
 * @return {void}
 */
window.digiriskdolibarr.actionplanDashboard.originLayout = function() {
    var self  = window.digiriskdolibarr.actionplanDashboard;
    var state = self.state;

    state.layout = self.clone(state.origin);
    state.base   = 'origin';
    self.render();
};

/**
 * Save the layout for the user, or for every user without their own
 *
 * A layout left as the default one is not stored: the user follows the layout of the entity, the entity the original
 * one, and both keep up with what changes later.
 *
 * @return {void}
 */
window.digiriskdolibarr.actionplanDashboard.saveLayout = function() {
    var self   = window.digiriskdolibarr.actionplanDashboard;
    var state  = self.state;
    var forAll = $(this).data('scope') === 'all';
    var reset  = forAll ? state.base === 'origin' : state.base === 'entity' || (state.base === 'origin' && !state.entity);
    var data   = {
        action: reset ? 'resetDashboardLayout' : 'saveDashboardLayout',
        token: window.saturne.toolbox.getToken(),
        scope: forAll ? 'all' : 'user'
    };

    // Nothing changed since the layout of the user was loaded or saved
    if (!forAll && state.base === 'user') {
        self.stopEdit();
        return;
    }

    if (!reset) {
        var stored   = self.toStored(state.layout);
        data.items   = stored.items;
        data.removed = stored.removed;
    }

    state.$dashboard.find('.apd-edit-save').prop('disabled', true);
    $.ajax({
        url: state.$dashboard.data('layout-url'),
        type: 'POST',
        dataType: 'json',
        data: data,
        success: function() {
            if (forAll) {
                state.entity = reset ? null : self.clone(state.layout);
                state.base   = reset ? 'origin' : 'entity';
            } else if (!reset) {
                state.base = 'user';
            }
            self.stopEdit();
            if ($.jnotify) {
                $.jnotify(state.$dashboard.data(forAll ? 'label-saved-for-all' : 'label-saved'));
            }
        },
        error: function() {
            if ($.jnotify) {
                $.jnotify(state.$dashboard.data('label-error'), 'error', true);
            }
        },
        complete: function() {
            state.$dashboard.find('.apd-edit-save').prop('disabled', false);
        }
    });
};

/**
 * Take a widget off the board, the others fill its room
 *
 * @return {void}
 */
window.digiriskdolibarr.actionplanDashboard.removeWidget = function() {
    var self  = window.digiriskdolibarr.actionplanDashboard;
    var state = self.state;
    var id    = $(this).closest('.apd-widget').data('widget');

    state.layout = state.layout.filter(function(item) {
        return item.id !== id;
    });
    state.base = null;
    self.$widget(id).prop('hidden', true);
    self.settle(state.layout);
    self.apply();
    self.updateMissing();
};

/**
 * Open the list of the widgets to add
 *
 * @return {void}
 */
window.digiriskdolibarr.actionplanDashboard.openDrawer = function() {
    window.digiriskdolibarr.actionplanDashboard.updateMissing();
    window.digiriskdolibarr.actionplanDashboard.state.$dashboard.addClass('actionplan-dashboard--drawer');
};

/**
 * Close the list of the widgets to add
 *
 * @return {void}
 */
window.digiriskdolibarr.actionplanDashboard.closeDrawer = function() {
    window.digiriskdolibarr.actionplanDashboard.state.$dashboard.removeClass('actionplan-dashboard--drawer');
};

/**
 * Put a widget back: at the bottom, at its default width and the height of its content, then it moves up into the
 * first room it fits
 *
 * @return {void}
 */
window.digiriskdolibarr.actionplanDashboard.addWidget = function() {
    var self    = window.digiriskdolibarr.actionplanDashboard;
    var state   = self.state;
    var id      = $(this).data('widget');
    var item    = self.newItem(state.layout, id);
    var $widget = self.$widget(id);

    state.layout.push(item);
    state.base = null;
    self.place($widget, item);
    $widget.prop('hidden', false);
    self.settle(state.layout);
    self.apply();
    self.updateMissing();
    self.closeDrawer();
    $widget.get(0).scrollIntoView({behavior: 'smooth', block: 'center'});
    $widget.removeClass('apd-widget--flash');
    requestAnimationFrame(function() {
        $widget.addClass('apd-widget--flash');
    });
};

/* ===== Gestures: move a widget, resize it by its right edge, its bottom edge or its corner ===== */

/**
 * Width of a column and height of a row, in px
 *
 * @return {Object} col, row
 */
window.digiriskdolibarr.actionplanDashboard.cellSize = function() {
    var self = window.digiriskdolibarr.actionplanDashboard;

    return {col: (self.state.$board.innerWidth() - (self.COLS - 1) * self.GAP) / self.COLS, row: self.ROW};
};

/**
 * Catch a widget: by a handle it is resized, anywhere else a copy of it follows the pointer
 *
 * @param  {Event} event Pointer down event
 * @return {void}
 */
window.digiriskdolibarr.actionplanDashboard.startGesture = function(event) {
    var self    = window.digiriskdolibarr.actionplanDashboard;
    var state   = self.state;
    var $widget = $(this);
    var $handle = $(event.target).closest('.apd-widget__resize');

    if (event.button !== 0 || $(event.target).closest('.apd-widget__remove').length) {
        return;
    }
    event.preventDefault();

    var rect = this.getBoundingClientRect();
    state.gesture = {
        $widget: $widget,
        id: $widget.data('widget'),
        start: self.clone(state.layout),
        x0: event.clientX,
        y0: event.clientY,
        pointerY: event.clientY,
        rect: rect,
        mode: $handle.length ? $handle.data('resize') : 'move',
        cell: null
    };

    if (state.gesture.mode === 'move') {
        state.gesture.$ghost = $widget.clone().removeAttr('data-widget').addClass('apd-ghost').css({
            width: rect.width,
            height: rect.height,
            left: rect.left,
            top: rect.top,
            gridColumn: '',
            gridRow: ''
        }).appendTo(state.$dashboard);
        $widget.addClass('apd-widget--placeholder');
        $('body').addClass('apd-dragging');
        self.autoScroll();
    } else {
        $widget.addClass('apd-widget--resizing');
        $('body').addClass('apd-resizing apd-resizing--' + state.gesture.mode);
        state.gesture.$tip = $('<span class="apd-size-tip"></span>').appendTo($widget);
        self.sizeTip(self.itemOf(state.layout, state.gesture.id));
    }
};

/**
 * Follow the pointer: the widget takes the cells under it, or the size the pointer gives, and the others make room
 *
 * @param  {Event} event Pointer move event
 * @return {void}
 */
window.digiriskdolibarr.actionplanDashboard.moveGesture = function(event) {
    var self    = window.digiriskdolibarr.actionplanDashboard;
    var state   = self.state;
    var gesture = state ? state.gesture : null;

    if (!gesture) {
        return;
    }
    gesture.pointerY = event.clientY;

    var cell   = self.cellSize();
    var grid   = state.$board.get(0).getBoundingClientRect();
    var before = self.itemOf(gesture.start, gesture.id);
    var next   = self.clone(gesture.start);
    var item   = self.itemOf(next, gesture.id);
    var minW   = state.catalog[gesture.id].minW;
    var minH   = state.catalog[gesture.id].minH;

    if (gesture.mode === 'move') {
        var left = gesture.rect.left + event.clientX - gesture.x0;
        var top  = gesture.rect.top + event.clientY - gesture.y0;
        gesture.$ghost.css({left: left, top: top});
        item.w  = item.pw;
        item.x  = Math.max(0, Math.min(self.COLS - item.w, Math.round((left - grid.left) / (cell.col + self.GAP))));
        item.y  = Math.max(0, Math.round((top - grid.top) / (cell.row + self.GAP)));
        item.px = item.x;
    } else {
        if (gesture.mode !== 's') {
            item.w  = Math.max(minW, Math.min(self.COLS - item.x, Math.round((gesture.rect.width + event.clientX - gesture.x0 + self.GAP) / (cell.col + self.GAP))));
            item.pw = item.w;
            item.px = item.x;
        }
        if (gesture.mode !== 'e') {
            item.h  = Math.max(minH, Math.round((gesture.rect.height + event.clientY - gesture.y0 + self.GAP) / (cell.row + self.GAP)));
            item.ph = item.h;
        }
        self.adaptRightNeighbours(next, before, item);
    }

    var key = [item.x, item.y, item.w, item.h].join(',');
    if (key === gesture.cell) {
        return;
    }
    gesture.cell = key;
    self.settle(next, item);
    state.layout = next;
    self.apply(gesture.mode === 'move' ? null : gesture.id);
    if (gesture.$tip) {
        self.sizeTip(item);
    }
};

/**
 * Widened or narrowed, a widget takes from its right neighbour or gives it back the columns, so the neighbour stays
 * on the line
 *
 * @param  {Array}  next   Layout being built
 * @param  {Object} before Widget before the gesture
 * @param  {Object} item   Widget being resized
 * @return {void}
 */
window.digiriskdolibarr.actionplanDashboard.adaptRightNeighbours = function(next, before, item) {
    var self  = window.digiriskdolibarr.actionplanDashboard;
    var state = self.state;
    var delta = item.w - before.w;

    if (!delta) {
        return;
    }
    next.forEach(function(neighbour) {
        var start    = self.itemOf(state.gesture.start, neighbour.id);
        var touching = start.id !== before.id && start.x === before.x + before.w && start.y < before.y + before.h && start.y + start.h > before.y;
        if (touching && (delta < 0 || start.w - delta >= state.catalog[neighbour.id].minW)) {
            neighbour.x  = start.x + delta;
            neighbour.w  = start.w - delta;
            neighbour.px = neighbour.x;
            neighbour.pw = neighbour.w;
        }
    });
};

/**
 * Tell the size of the widget being resized: its share of the width and its height
 *
 * @param  {Object} item Widget
 * @return {void}
 */
window.digiriskdolibarr.actionplanDashboard.sizeTip = function(item) {
    var self       = window.digiriskdolibarr.actionplanDashboard;
    var $dashboard = self.state.$dashboard;
    var fractions  = {3: '¼', 4: '⅓', 6: '½', 8: '⅔', 9: '¾'};
    var height     = item.h * self.ROW + (item.h - 1) * self.GAP;
    var label;

    if (item.w === self.COLS) {
        label = $dashboard.data('label-size-full').replace('%s', height);
    } else if (fractions[item.w]) {
        label = $dashboard.data('label-size-fraction').replace('%s', fractions[item.w]).replace('%s', height);
    } else {
        label = $dashboard.data('label-size-columns').replace('%s', item.w).replace('%s', height);
    }
    self.state.gesture.$tip.text(label);
};

/**
 * Let the widget go: it settles on its cells, and moves up too when there is room above
 *
 * @return {void}
 */
window.digiriskdolibarr.actionplanDashboard.endGesture = function() {
    var self    = window.digiriskdolibarr.actionplanDashboard;
    var state   = self.state;
    var gesture = state ? state.gesture : null;

    if (!gesture) {
        return;
    }
    state.gesture = null;
    self.settle(state.layout);
    self.apply(gesture.mode === 'move' ? null : gesture.id);
    if (JSON.stringify(self.toStored(state.layout)) !== JSON.stringify(self.toStored(gesture.start))) {
        state.base = null;
    }

    if (gesture.mode === 'move') {
        var target = gesture.$widget.get(0).getBoundingClientRect();
        gesture.$ghost.css({transition: 'left .15s, top .15s', left: target.left, top: target.top});
        setTimeout(function() {
            gesture.$ghost.remove();
            gesture.$widget.removeClass('apd-widget--placeholder');
        }, 150);
        $('body').removeClass('apd-dragging');
    } else {
        gesture.$widget.removeClass('apd-widget--resizing');
        gesture.$tip.remove();
        $('body').removeClass('apd-resizing apd-resizing--e apd-resizing--s apd-resizing--se');
    }
};

/**
 * Scroll the page while a widget is carried near the top or the bottom of the window
 *
 * @return {void}
 */
window.digiriskdolibarr.actionplanDashboard.autoScroll = function() {
    var self    = window.digiriskdolibarr.actionplanDashboard;
    var gesture = self.state.gesture;
    var edge    = 70;

    if (!gesture || gesture.mode !== 'move') {
        return;
    }
    if (gesture.pointerY < edge) {
        window.scrollBy(0, -Math.ceil((edge - gesture.pointerY) / 4));
    } else if (gesture.pointerY > window.innerHeight - edge) {
        window.scrollBy(0, Math.ceil((gesture.pointerY - window.innerHeight + edge) / 4));
    }
    requestAnimationFrame(self.autoScroll);
};

/* ===== Due dates chart ===== */

/**
 * Show the finished, on time and late actions due in the hovered month
 *
 * Each count comes as "label|count" in a data attribute of the month, already translated by the page.
 *
 * @return {void}
 */
window.digiriskdolibarr.actionplanDashboard.showTooltip = function() {
    var $hit     = $(this);
    var $plot    = $hit.closest('.apd-chart__plot');
    var $tooltip = $plot.find('.apd-chart__tooltip');
    var nbMonth  = $plot.find('.apd-chart__hit').length;
    var index    = parseInt($hit.data('index'), 10);

    $plot.find('.apd-chart__hit').removeClass('is-hovered');
    $hit.addClass('is-hovered');

    $tooltip.empty().append($('<strong>').text($hit.data('title')));
    ['done', 'todo', 'late'].forEach(function(state) {
        var parts = String($hit.data(state)).split('|');
        $tooltip.append($('<span class="apd-chart__tooltip-row">')
            .append($('<span class="apd-chart__tooltip-key">').addClass('apd-chart__tooltip-key--' + state).text(parts[0]))
            .append($('<span>').text(parts[1])));
    });

    // The tooltip sits over the middle of its month, kept inside the plot at both ends
    var plotWidth = $plot.width();
    var center    = (index + 0.5) / nbMonth * plotWidth;
    var half      = $tooltip.outerWidth() / 2 || 80;
    $tooltip.css('left', Math.min(Math.max(center, half), plotWidth - half) + 'px');
    $tooltip.prop('hidden', false);
};

/**
 * Hide the tooltip of the due dates chart
 *
 * @return {void}
 */
window.digiriskdolibarr.actionplanDashboard.hideTooltip = function() {
    var $plot = $(this).closest('.apd-chart__plot');

    $(this).removeClass('is-hovered');
    $plot.find('.apd-chart__tooltip').prop('hidden', true);
};
