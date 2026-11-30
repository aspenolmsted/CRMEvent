<?php

if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

require_once('include/MVC/View/SugarView.php');

class ev_VenuesViewMapeditor extends SugarView
{
    public function display()
    {
        $recordId = $_REQUEST['record'] ?? '';
        $venue = BeanFactory::getBean('ev_Venues', $recordId);
        if (!$venue || empty($venue->id)) {
            echo '<div class="alert alert-danger">Venue not found.</div>';
            return;
        }

        $venueName = htmlspecialchars($venue->name, ENT_QUOTES, 'UTF-8');
        $venueId = htmlspecialchars($venue->id, ENT_QUOTES, 'UTF-8');
        $layoutJson = !empty($venue->layout_json) ? $venue->layout_json : '{"items":[]}';
        $safeJson = htmlspecialchars($layoutJson, ENT_QUOTES, 'UTF-8');
?>
        <div style="padding: 15px;">
            <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px; margin-bottom: 8px;">
                <div>
                    <h2 style="margin: 0 0 4px 0;">Seating Map Designer: <?php echo $venueName; ?></h2>
                    <p style="margin: 0;">Click a section to edit its details, or drag it to reposition it. Save the map to apply your changes.</p>
                </div>
                <div style="display: flex; gap: 8px;">
                    <button type="button" id="btnModeSeats" class="button primary" onclick="setDesignerMode('seats')">1. Seating Sections &amp; Stage</button>
                    <button type="button" id="btnModeAreas" class="button" onclick="setDesignerMode('areas')">2. Area Maps (Drill-Down)</button>
                </div>
            </div>

            <!-- Toolbar 1: Seating Sections & Stage -->
            <div id="toolbarSeats" style="margin-bottom: 12px; display: flex; gap: 10px; flex-wrap: wrap; align-items: center; background: #f5f7fa; padding: 10px; border: 1px solid #d9e1e8; border-radius: 4px;">
                <label>Label: <input type="text" id="itemLabel" value="Left Orchestra" style="width: 115px; padding: 4px;" /></label>
                <label>Start Row: <input type="text" id="itemStartRow" value="A" maxlength="2" style="width: 42px; padding: 4px; text-transform: uppercase;" /></label>
                <label>Seats / Cols: <input type="number" id="itemCols" value="8" min="1" max="40" style="width: 55px; padding: 4px;" /></label>
                <label>Starting Seat: <input type="number" id="itemSeatStart" value="1" step="1" style="width: 60px; padding: 4px;" /></label>
                <label>Seat Increment: <input type="number" id="itemSeatIncrement" value="1" step="1" style="width: 60px; padding: 4px;" title="Use a negative number to count seats down." /></label>
                <label>Rows: <input type="number" id="itemRows" value="4" min="1" max="26" style="width: 50px; padding: 4px;" /></label>
                <label>Angle (&deg;): <input type="number" id="itemAngle" value="0" min="-180" max="180" step="5" style="width: 55px; padding: 4px;" title="Tilt angle in degrees (e.g. 20 for Left Orchestra, -20 for Right Orchestra)" /></label>
                <label>Curve (&deg;): <input type="number" id="itemCurve" value="0" min="0" max="120" step="5" style="width: 55px; padding: 4px;" title="Arc spread in degrees (e.g. 30 for curved Center Orchestra)" /></label>
                <label>Tier:
                    <select id="itemSeatType" style="padding: 4px;">
                        <option value="Standard">Standard</option>
                        <option value="VIP">VIP</option>
                        <option value="Accessible">Accessible (ADA)</option>
                        <option value="Obstructed">Obstructed</option>
                    </select>
                </label>
                <button type="button" class="button" onclick="addRowGrid()">+ Add Row Section</button>
                <button type="button" class="button" onclick="addBanquetTable()">+ Add Banquet Table</button>
                <button type="button" class="button" onclick="addStage()">+ Add Stage / Podium</button>
                <button type="button" class="button" onclick="clearMap()" style="color: #a94442;">Clear Canvas</button>
            </div>

            <div id="seatAreaContext" style="display: none; margin-bottom: 12px; padding: 8px 10px; background: #eff6ff; border: 1px solid #bfdbfe; border-radius: 4px; justify-content: space-between; align-items: center; gap: 10px;">
                <span id="seatAreaContextLabel"></span>
                <button type="button" class="button" onclick="backToAreaOverview()">Back to Area Overview</button>
            </div>

            <div id="itemEditBar" style="display: none; margin-bottom: 12px; padding: 10px; background: #eff6ff; border: 1px solid #bfdbfe; border-radius: 4px;">
                <strong id="itemEditTitle">Edit Selected Section</strong>
                <div style="display: flex; gap: 10px; flex-wrap: wrap; align-items: center; margin-top: 8px;">
                    <label>Label: <input type="text" id="editItemLabel" style="width: 140px; padding: 4px;" /></label>
                    <span id="editGridFields" style="display: none; gap: 10px; flex-wrap: wrap; align-items: center;">
                        <label>Start Row: <input type="text" id="editItemStartRow" maxlength="2" style="width: 42px; padding: 4px; text-transform: uppercase;" /></label>
                        <label>Seats / Cols: <input type="number" id="editItemCols" min="1" max="40" style="width: 55px; padding: 4px;" /></label>
                        <label>Rows: <input type="number" id="editItemRows" min="1" max="26" style="width: 50px; padding: 4px;" /></label>
                        <label>Angle (&deg;): <input type="number" id="editItemAngle" min="-180" max="180" step="5" style="width: 55px; padding: 4px;" /></label>
                        <label>Curve (&deg;): <input type="number" id="editItemCurve" min="0" max="120" step="5" style="width: 55px; padding: 4px;" /></label>
                    </span>
                    <label id="editTableSeatsField" style="display: none;">Seats: <input type="number" id="editItemTableSeats" min="1" max="40" style="width: 55px; padding: 4px;" /></label>
                    <span id="editSeatNumberFields" style="display: none; gap: 10px; flex-wrap: wrap; align-items: center;">
                        <label>Starting Seat: <input type="number" id="editItemSeatStart" step="1" style="width: 60px; padding: 4px;" /></label>
                        <label>Seat Increment: <input type="number" id="editItemSeatIncrement" step="1" style="width: 60px; padding: 4px;" title="Use a negative number to count seats down." /></label>
                    </span>
                    <label id="editSeatTypeField" style="display: none;">Seat Type:
                        <select id="editItemSeatType" style="padding: 4px;">
                            <option value="Standard">Standard</option>
                            <option value="VIP">VIP</option>
                            <option value="Accessible">Accessible (ADA)</option>
                            <option value="Obstructed">Obstructed</option>
                        </select>
                    </label>
                    <button type="button" class="button primary" onclick="saveSelectedItem()">Save Changes</button>
                    <button type="button" class="button" onclick="deleteSelectedItem()" style="color: #a94442;">Delete Item</button>
                    <button type="button" class="button" onclick="cancelItemEdit()">Done</button>
                </div>
            </div>

            <!-- Toolbar 2: Area Maps (Drill-Down) -->
            <div id="toolbarAreas" style="display: none; margin-bottom: 12px; background: #f5f7fa; padding: 10px; border: 1px solid #d9e1e8; border-radius: 4px;">
                <div style="display: flex; gap: 10px; flex-wrap: wrap; align-items: center; margin-bottom: 8px;">
                    <label>Overview Floorplan Image:
                        <input type="text" id="ovImageUrl" placeholder="/suitecrm/upload/venue_maps/floorplan.png" style="width: 260px; padding: 4px;" oninput="updateOverviewImage(this.value)" />
                    </label>
                    <label class="button" style="margin: 0; cursor: pointer;">
                        Upload Image
                        <input type="file" accept="image/*" style="display: none;" onchange="uploadMapImage(this, 'overview')" />
                    </label>
                    <button type="button" id="btnStartPoly" class="button primary" onclick="startAreaPolygon()">+ Draw Area Polygon</button>
                    <button type="button" id="btnFinishPoly" class="button" style="display: none; background: #10b981; color: #fff;" onclick="finishAreaPolygon()">Finish Polygon</button>
                    <label>Edit Area:
                        <select id="areaSelect" style="padding: 4px; min-width: 150px;" onchange="selectArea(this.value)">
                            <option value="">-- Select Area --</option>
                        </select>
                    </label>
                </div>

                <div id="areaEditBar" style="display: none; padding-top: 8px; border-top: 1px solid #d9e1e8; gap: 12px; flex-wrap: wrap; align-items: center;">
                    <label>Area Name:
                        <input type="text" id="areaLabelInput" style="width: 150px; padding: 4px;" oninput="updateSelectedAreaLabel(this.value)" />
                    </label>
                    <label>Detail Map Image (Optional):
                        <input type="text" id="areaBgInput" placeholder="/suitecrm/upload/venue_maps/section.png" style="width: 230px; padding: 4px;" oninput="updateSelectedAreaBg(this.value)" />
                    </label>
                    <label class="button" style="margin: 0; cursor: pointer;">
                        Upload Detail Image
                        <input type="file" accept="image/*" style="display: none;" onchange="uploadMapImage(this, 'area')" />
                    </label>
                    <button type="button" class="button primary" onclick="editAreaSeatLayout()">Edit Area Seating Layout</button>
                    <button type="button" class="button" style="color: #a94442;" onclick="deleteSelectedArea()">Delete Area</button>
                    <div style="width: 100%; margin-top: 4px;">
                        <strong>Included Sections:</strong>
                        <span id="areaSectionsCheckboxes" style="display: inline-flex; gap: 12px; flex-wrap: wrap; margin-left: 8px;"></span>
                    </div>
                </div>
            </div>

            <div id="polyHint" style="display: none; margin-bottom: 8px; padding: 6px 10px; background: #eff6ff; border: 1px solid #bfdbfe; border-radius: 4px; color: #1e40af; font-size: 12px;">
                Click on the venue floorplan to place polygon corners. Double-click or click <strong>Finish Polygon</strong> when done.
            </div>

            <div style="border: 2px solid #cbd5e1; background: #ffffff; width: 900px; height: 560px; position: relative; overflow: hidden; border-radius: 4px;">
                <img id="venueBgUnderlay" src="" alt="" style="display: none; position: absolute; inset: 0; width: 900px; height: 560px; object-fit: contain; pointer-events: none;" />
                <svg id="venueCanvas" width="900" height="560" style="position: relative; z-index: 1; cursor: grab; user-select: none;"></svg>
            </div>

            <form method="POST" action="index.php" style="margin-top: 15px;" onsubmit="prepareSubmit()">
                <input type="hidden" name="module" value="ev_Venues" />
                <input type="hidden" name="action" value="savemap" />
                <input type="hidden" name="record" value="<?php echo $venueId; ?>" />
                <input type="hidden" id="layout_json_input" name="layout_json" value="<?php echo $safeJson; ?>" />
                <input type="submit" class="button primary" value="Save Seating Map &amp; Generate Seats" />
                <a href="index.php?module=ev_Venues&amp;action=DetailView&amp;record=<?php echo $venueId; ?>" class="button">Cancel</a>
            </form>
        </div>

        <script>
            (function() {
                var raw = document.getElementById('layout_json_input').value;
                var ta = document.createElement('textarea');
                ta.innerHTML = raw;

                var state = {
                    items: [],
                    areas: [],
                    overview_image: '',
                    overview_width: 900,
                    overview_height: 560
                };
                try {
                    var parsed = JSON.parse(ta.value);
                    if (parsed && typeof parsed === 'object') {
                        state.items = Array.isArray(parsed.items) ? parsed.items : [];
                        state.areas = Array.isArray(parsed.areas) ? parsed.areas : [];
                        state.overview_image = parsed.overview_image || '';
                        state.overview_width = parsed.overview_width || 900;
                        state.overview_height = parsed.overview_height || 560;
                    }
                } catch (e) {}

                var svg = document.getElementById('venueCanvas');
                var bgImg = document.getElementById('venueBgUnderlay');
                var designerMode = 'seats';
                var draggingIndex = null;
                var selectedItemIdx = null;
                var draggingVertex = null;
                var offsetX = 0,
                    offsetY = 0;
                var itemCounter = state.items.length + 1;

                var selectedAreaIdx = null;
                var activeSeatAreaIdx = null;
                var isDrawingPoly = false;
                var draftPolyPts = [];

                function getCanvasCoords(evt) {
                    var rect = svg.getBoundingClientRect();
                    return {
                        x: Math.round(evt.clientX - rect.left),
                        y: Math.round(evt.clientY - rect.top)
                    };
                }

                function parsePoly(str) {
                    if (!str) return [];
                    return str.trim().split(/\s+/).map(function(pair) {
                        var p = pair.split(',');
                        return {
                            x: Number(p[0] || 0),
                            y: Number(p[1] || 0)
                        };
                    });
                }

                function serializePoly(pts) {
                    return pts.map(function(p) {
                        return Math.round(p.x) + ',' + Math.round(p.y);
                    }).join(' ');
                }

                function selectItemForEditing(idx) {
                    var item = state.items[idx];
                    if (!item) return;

                    selectedItemIdx = idx;
                    document.getElementById('itemEditBar').style.display = 'block';
                    document.getElementById('itemEditTitle').textContent = 'Edit '
                        + (item.type === 'grid' ? 'Row Section' : item.type === 'table' ? 'Banquet Table' : 'Stage / Podium');
                    document.getElementById('editItemLabel').value = item.label || '';

                    var gridFields = document.getElementById('editGridFields');
                    var tableSeatsField = document.getElementById('editTableSeatsField');
                    var seatNumberFields = document.getElementById('editSeatNumberFields');
                    var seatTypeField = document.getElementById('editSeatTypeField');
                    gridFields.style.display = item.type === 'grid' ? 'inline-flex' : 'none';
                    tableSeatsField.style.display = item.type === 'table' ? 'inline-block' : 'none';
                    seatNumberFields.style.display = (item.type === 'grid' || item.type === 'table') ? 'inline-flex' : 'none';
                    seatTypeField.style.display = (item.type === 'grid' || item.type === 'table') ? 'inline-block' : 'none';

                    if (item.type === 'grid') {
                        document.getElementById('editItemStartRow').value = item.start_row || 'A';
                        document.getElementById('editItemCols').value = item.cols || 8;
                        document.getElementById('editItemRows').value = item.rows || 4;
                        document.getElementById('editItemAngle').value = item.angle || 0;
                        document.getElementById('editItemCurve').value = item.curve || 0;
                    }
                    if (item.type === 'grid' || item.type === 'table') {
                        document.getElementById('editItemSeatStart').value = item.start_seat_number === undefined ? 1 : item.start_seat_number;
                        document.getElementById('editItemSeatIncrement').value = item.seat_increment === undefined ? 1 : item.seat_increment;
                        document.getElementById('editItemSeatType').value = item.seat_type || 'Standard';
                    }
                    if (item.type === 'table') {
                        document.getElementById('editItemTableSeats').value = item.seats || 8;
                    }
                }

                function itemBelongsToArea(item, area) {
                    if (item.type === 'stage') return true;
                    if (item.area_id && String(item.area_id) === String(area.id)) return true;
                    return Array.isArray(area.sections) && area.sections.indexOf(item.label) !== -1;
                }

                function assignItemToActiveArea(item) {
                    if (activeSeatAreaIdx === null || !state.areas[activeSeatAreaIdx]) return;

                    var area = state.areas[activeSeatAreaIdx];
                    item.area_id = area.id;
                    if (!Array.isArray(area.sections)) area.sections = [];
                    if (item.label && area.sections.indexOf(item.label) === -1) {
                        area.sections.push(item.label);
                    }
                }

                function centroid(pts) {
                    if (!pts.length) return {
                        x: 450,
                        y: 280
                    };
                    var sx = 0,
                        sy = 0;
                    pts.forEach(function(p) {
                        sx += p.x;
                        sy += p.y;
                    });
                    return {
                        x: Math.round(sx / pts.length),
                        y: Math.round(sy / pts.length)
                    };
                }

                function rowIndexToLabel(startLabel, offset) {
                    var clean = (startLabel || 'A').toUpperCase().replace(/[^A-Z]/g, '') || 'A';
                    var num = 0;
                    for (var i = 0; i < clean.length; i++) {
                        num = num * 26 + (clean.charCodeAt(i) - 64);
                    }
                    num += offset;
                    var out = '';
                    while (num > 0) {
                        var rem = (num - 1) % 26;
                        out = String.fromCharCode(65 + rem) + out;
                        num = Math.floor((num - 1) / 26);
                    }
                    return out;
                }

                function computeGridSeatPositions(item) {
                    var rows = item.rows || 3;
                    var cols = item.cols || 8;
                    var startRow = item.start_row || 'A';
                    var startSeatNumber = item.start_seat_number === undefined ? 1 : Number(item.start_seat_number);
                    var seatIncrement = item.seat_increment === undefined ? 1 : Number(item.seat_increment);
                    var angleDeg = parseFloat(item.angle) || 0;
                    var curveDeg = parseFloat(item.curve) || 0;
                    var angleRad = (angleDeg * Math.PI) / 180;
                    var spacing = 28;
                    var seats = [];

                    if (curveDeg > 0 && cols > 1) {
                        var curveRad = (curveDeg * Math.PI) / 180;
                        var baseRadius = ((cols - 1) * spacing) / curveRad;
                        for (var r = 0; r < rows; r++) {
                            var rLabel = rowIndexToLabel(startRow, r);
                            var radius = baseRadius + r * spacing;
                            for (var c = 0; c < cols; c++) {
                                var t = (c / (cols - 1)) - 0.5;
                                var theta = t * curveRad;
                                var localX = radius * Math.sin(theta);
                                var localY = (radius * Math.cos(theta)) - baseRadius;
                                var rotX = localX * Math.cos(angleRad) - localY * Math.sin(angleRad);
                                var rotY = localX * Math.sin(angleRad) + localY * Math.cos(angleRad);
                                seats.push({
                                    row: rLabel,
                                    col: c + 1,
                                    seat_number: startSeatNumber + c * seatIncrement,
                                    dx: Math.round(rotX),
                                    dy: Math.round(rotY)
                                });
                            }
                        }
                    } else {
                        var halfW = ((cols - 1) * spacing) / 2;
                        for (var r = 0; r < rows; r++) {
                            var rLabel = rowIndexToLabel(startRow, r);
                            for (var c = 0; c < cols; c++) {
                                var localX = (c * spacing) - halfW;
                                var localY = r * spacing;
                                var rotX = localX * Math.cos(angleRad) - localY * Math.sin(angleRad);
                                var rotY = localX * Math.sin(angleRad) + localY * Math.cos(angleRad);
                                seats.push({
                                    row: rLabel,
                                    col: c + 1,
                                    seat_number: startSeatNumber + c * seatIncrement,
                                    dx: Math.round(rotX),
                                    dy: Math.round(rotY)
                                });
                            }
                        }
                    }
                    return seats;
                }

                function render() {
                    while (svg.firstChild) {
                        svg.removeChild(svg.firstChild);
                    }

                    if (designerMode === 'areas') {
                        svg.style.cursor = isDrawingPoly ? 'crosshair' : 'default';

                        if (state.overview_image) {
                            bgImg.src = state.overview_image;
                            bgImg.style.display = 'block';
                        } else {
                            bgImg.style.display = 'none';
                            var hint = document.createElementNS('http://www.w3.org/2000/svg', 'text');
                            hint.setAttribute('x', 450);
                            hint.setAttribute('y', 280);
                            hint.setAttribute('text-anchor', 'middle');
                            hint.setAttribute('fill', '#94a3b8');
                            hint.setAttribute('font-size', '14');
                            hint.textContent = 'Upload an Overview Floorplan Image above, then click "+ Draw Area Polygon"';
                            svg.appendChild(hint);
                        }

                        state.areas.forEach(function(area, idx) {
                            var pts = parsePoly(area.polygon);
                            if (pts.length < 3) return;
                            var isSel = (idx === selectedAreaIdx);

                            var poly = document.createElementNS('http://www.w3.org/2000/svg', 'polygon');
                            poly.setAttribute('points', serializePoly(pts));
                            poly.setAttribute('fill', isSel ? 'rgba(37, 99, 235, 0.30)' : 'rgba(16, 185, 129, 0.25)');
                            poly.setAttribute('stroke', isSel ? '#1d4ed8' : '#059669');
                            poly.setAttribute('stroke-width', isSel ? '3' : '2');
                            poly.style.cursor = 'pointer';
                            poly.addEventListener('click', function(evt) {
                                if (isDrawingPoly) return;
                                evt.stopPropagation();
                                selectArea(String(idx));
                            });
                            svg.appendChild(poly);

                            var c = centroid(pts);
                            var lbl = document.createElementNS('http://www.w3.org/2000/svg', 'text');
                            lbl.setAttribute('x', area.label_x || c.x);
                            lbl.setAttribute('y', area.label_y || c.y);
                            lbl.setAttribute('text-anchor', 'middle');
                            lbl.setAttribute('fill', '#0f172a');
                            lbl.setAttribute('font-size', '13');
                            lbl.setAttribute('font-weight', 'bold');
                            lbl.setAttribute('pointer-events', 'none');
                            lbl.textContent = area.label || area.id;
                            svg.appendChild(lbl);

                            if (isSel) {
                                pts.forEach(function(pt, vIdx) {
                                    var handle = document.createElementNS('http://www.w3.org/2000/svg', 'circle');
                                    handle.setAttribute('cx', pt.x);
                                    handle.setAttribute('cy', pt.y);
                                    handle.setAttribute('r', 6);
                                    handle.setAttribute('fill', '#2563eb');
                                    handle.setAttribute('stroke', '#ffffff');
                                    handle.setAttribute('stroke-width', '2');
                                    handle.style.cursor = 'move';
                                    handle.addEventListener('mousedown', function(evt) {
                                        evt.stopPropagation();
                                        draggingVertex = {
                                            areaIdx: idx,
                                            ptIdx: vIdx
                                        };
                                    });
                                    svg.appendChild(handle);
                                });
                            }
                        });

                        if (isDrawingPoly && draftPolyPts.length > 0) {
                            var draftLine = document.createElementNS('http://www.w3.org/2000/svg', 'polyline');
                            draftLine.setAttribute('points', serializePoly(draftPolyPts));
                            draftLine.setAttribute('fill', 'rgba(37, 99, 235, 0.15)');
                            draftLine.setAttribute('stroke', '#2563eb');
                            draftLine.setAttribute('stroke-width', '2');
                            draftLine.setAttribute('stroke-dasharray', '5,4');
                            svg.appendChild(draftLine);

                            draftPolyPts.forEach(function(p) {
                                var dot = document.createElementNS('http://www.w3.org/2000/svg', 'circle');
                                dot.setAttribute('cx', p.x);
                                dot.setAttribute('cy', p.y);
                                dot.setAttribute('r', 5);
                                dot.setAttribute('fill', '#2563eb');
                                svg.appendChild(dot);
                            });
                        }
                        return;
                    }

                    // Standard Seat Grids & Stage Canvas
                    var seatArea = activeSeatAreaIdx !== null ? state.areas[activeSeatAreaIdx] : null;
                    if (seatArea && seatArea.background_image) {
                        bgImg.src = seatArea.background_image;
                        bgImg.style.display = 'block';
                    } else {
                        bgImg.style.display = 'none';
                    }
                    svg.style.cursor = 'grab';
                    state.items.forEach(function(item, idx) {
                        if (seatArea && !itemBelongsToArea(item, seatArea)) return;

                        var g = document.createElementNS('http://www.w3.org/2000/svg', 'g');
                        g.setAttribute('transform', 'translate(' + item.x + ',' + item.y + ')');
                        g.style.cursor = 'move';
                        if (idx === selectedItemIdx) {
                            g.style.filter = 'drop-shadow(0 0 5px #2563eb)';
                        }

                        if (item.type === 'stage') {
                            var rect = document.createElementNS('http://www.w3.org/2000/svg', 'rect');
                            rect.setAttribute('x', -120);
                            rect.setAttribute('y', -25);
                            rect.setAttribute('width', 240);
                            rect.setAttribute('height', 50);
                            rect.setAttribute('rx', 6);
                            rect.setAttribute('fill', '#1e293b');
                            g.appendChild(rect);

                            var txt = document.createElementNS('http://www.w3.org/2000/svg', 'text');
                            txt.setAttribute('text-anchor', 'middle');
                            txt.setAttribute('dy', '5');
                            txt.setAttribute('fill', '#ffffff');
                            txt.setAttribute('font-size', '13');
                            txt.setAttribute('font-weight', 'bold');
                            txt.textContent = item.label || 'STAGE';
                            g.appendChild(txt);
                        } else if (item.type === 'table') {
                            var circle = document.createElementNS('http://www.w3.org/2000/svg', 'circle');
                            circle.setAttribute('r', 26);
                            circle.setAttribute('fill', item.seat_type === 'VIP' ? '#fef3c7' : '#e0f2fe');
                            circle.setAttribute('stroke', item.seat_type === 'VIP' ? '#d97706' : '#0284c7');
                            circle.setAttribute('stroke-width', '2');
                            g.appendChild(circle);

                            var seats = item.seats || 8;
                            for (var s = 0; s < seats; s++) {
                                var angle = (2 * Math.PI * s) / seats;
                                var sc = document.createElementNS('http://www.w3.org/2000/svg', 'circle');
                                sc.setAttribute('cx', Math.round(38 * Math.cos(angle)));
                                sc.setAttribute('cy', Math.round(38 * Math.sin(angle)));
                                sc.setAttribute('r', 7);
                                sc.setAttribute('fill', '#10b981');
                                g.appendChild(sc);
                            }

                            var lbl = document.createElementNS('http://www.w3.org/2000/svg', 'text');
                            lbl.setAttribute('text-anchor', 'middle');
                            lbl.setAttribute('dy', '4');
                            lbl.setAttribute('font-size', '11');
                            lbl.setAttribute('font-weight', 'bold');
                            lbl.textContent = item.label;
                            g.appendChild(lbl);
                        } else if (item.type === 'grid') {
                            var computedSeats = computeGridSeatPositions(item);
                            var startRow = (item.start_row || 'A').toUpperCase();
                            var endRow = rowIndexToLabel(startRow, (item.rows || 3) - 1);

                            var title = document.createElementNS('http://www.w3.org/2000/svg', 'text');
                            title.setAttribute('text-anchor', 'middle');
                            title.setAttribute('x', 0);
                            title.setAttribute('y', -18);
                            title.setAttribute('font-size', '11');
                            title.setAttribute('font-weight', 'bold');
                            title.setAttribute('fill', '#1e293b');
                            title.textContent = item.label + ' [Rows ' + startRow + '-' + endRow + ']';
                            g.appendChild(title);

                            computedSeats.forEach(function(st) {
                                var seatDot = document.createElementNS('http://www.w3.org/2000/svg', 'circle');
                                seatDot.setAttribute('cx', st.dx);
                                seatDot.setAttribute('cy', st.dy);
                                seatDot.setAttribute('r', 9);
                                seatDot.setAttribute('fill', item.seat_type === 'VIP' ? '#f59e0b' : '#10b981');
                                seatDot.setAttribute('stroke', '#ffffff');
                                seatDot.setAttribute('stroke-width', '1');

                                var tip = document.createElementNS('http://www.w3.org/2000/svg', 'title');
                                tip.textContent = item.label + ' ' + st.row + '-' + st.seat_number;
                                seatDot.appendChild(tip);
                                g.appendChild(seatDot);

                                if (st.col === 1) {
                                    var rowTxt = document.createElementNS('http://www.w3.org/2000/svg', 'text');
                                    rowTxt.setAttribute('x', st.dx - 16);
                                    rowTxt.setAttribute('y', st.dy + 3);
                                    rowTxt.setAttribute('font-size', '9');
                                    rowTxt.setAttribute('fill', '#475569');
                                    rowTxt.textContent = st.row;
                                    g.appendChild(rowTxt);
                                }
                            });
                        }

                        g.addEventListener('mousedown', function(evt) {
                            evt.preventDefault();
                            var pt = getCanvasCoords(evt);
                            selectItemForEditing(idx);
                            draggingIndex = idx;
                            offsetX = pt.x - item.x;
                            offsetY = pt.y - item.y;
                        });

                        svg.appendChild(g);
                    });
                }

                svg.addEventListener('click', function(evt) {
                    if (designerMode !== 'areas' || !isDrawingPoly) return;
                    draftPolyPts.push(getCanvasCoords(evt));
                    render();
                });

                svg.addEventListener('dblclick', function(evt) {
                    if (designerMode === 'areas' && isDrawingPoly) {
                        evt.preventDefault();
                        finishAreaPolygon();
                    }
                });

                window.addEventListener('mousemove', function(evt) {
                    if (draggingVertex !== null) {
                        var pt = getCanvasCoords(evt);
                        var area = state.areas[draggingVertex.areaIdx];
                        var pts = parsePoly(area.polygon);
                        pts[draggingVertex.ptIdx] = {
                            x: Math.max(0, Math.min(900, pt.x)),
                            y: Math.max(0, Math.min(560, pt.y))
                        };
                        area.polygon = serializePoly(pts);
                        var c = centroid(pts);
                        area.label_x = c.x;
                        area.label_y = c.y;
                        render();
                        return;
                    }
                    if (draggingIndex === null) return;
                    var pt = getCanvasCoords(evt);
                    state.items[draggingIndex].x = Math.max(40, Math.min(860, Math.round(pt.x - offsetX)));
                    state.items[draggingIndex].y = Math.max(40, Math.min(520, Math.round(pt.y - offsetY)));
                    render();
                });

                window.addEventListener('mouseup', function() {
                    draggingIndex = null;
                    draggingVertex = null;
                });

                // Mode Switching & Area Map Handlers
                window.setDesignerMode = function(mode) {
                    designerMode = mode;
                    isDrawingPoly = false;
                    draftPolyPts = [];
                    document.getElementById('polyHint').style.display = 'none';
                    document.getElementById('btnFinishPoly').style.display = 'none';
                    document.getElementById('btnStartPoly').style.display = 'inline-block';

                    var isAreas = (mode === 'areas');
                    var seatAreaContext = document.getElementById('seatAreaContext');
                    var activeSeatArea = activeSeatAreaIdx !== null ? state.areas[activeSeatAreaIdx] : null;
                    document.getElementById('toolbarSeats').style.display = isAreas ? 'none' : 'flex';
                    document.getElementById('itemEditBar').style.display = isAreas || selectedItemIdx === null ? 'none' : 'block';
                    document.getElementById('toolbarAreas').style.display = isAreas ? 'block' : 'none';
                    seatAreaContext.style.display = !isAreas && activeSeatArea ? 'flex' : 'none';
                    if (activeSeatArea) {
                        document.getElementById('seatAreaContextLabel').textContent =
                            'Editing seating layout for "' + (activeSeatArea.label || activeSeatArea.id)
                            + "'. Only this area's sections are shown; new sections are added to this area.";
                    }
                    document.getElementById('btnModeSeats').className = isAreas ? 'button' : 'button primary';
                    document.getElementById('btnModeAreas').className = isAreas ? 'button primary' : 'button';

                    if (isAreas) {
                        document.getElementById('ovImageUrl').value = state.overview_image || '';
                        refreshAreaDropdown();
                    }
                    render();
                };

                window.updateOverviewImage = function(url) {
                    state.overview_image = url.trim();
                    render();
                };

                window.uploadMapImage = function(inputEl, target) {
                    if (!inputEl.files || !inputEl.files[0]) return;
                    var fd = new FormData();
                    fd.append('map_image', inputEl.files[0]);

                    fetch('index.php?entryPoint=ev_venue_upload', {
                            method: 'POST',
                            body: fd
                        })
                        .then(function(r) {
                            return r.json();
                        })
                        .then(function(res) {
                            if (!res || !res.success) {
                                alert((res && res.error) ? res.error : 'Image upload failed');
                                return;
                            }
                            if (target === 'overview') {
                                state.overview_image = res.url;
                                document.getElementById('ovImageUrl').value = res.url;
                                render();
                            } else if (target === 'area' && selectedAreaIdx !== null && state.areas[selectedAreaIdx]) {
                                state.areas[selectedAreaIdx].background_image = res.url;
                                document.getElementById('areaBgInput').value = res.url;
                            }
                        })
                        .catch(function(err) {
                            alert('Upload error: ' + err);
                        });
                };

                window.startAreaPolygon = function() {
                    isDrawingPoly = true;
                    draftPolyPts = [];
                    document.getElementById('btnStartPoly').style.display = 'none';
                    document.getElementById('btnFinishPoly').style.display = 'inline-block';
                    document.getElementById('polyHint').style.display = 'block';
                    render();
                };

                window.finishAreaPolygon = function() {
                    if (draftPolyPts.length < 3) {
                        alert('Click at least 3 corners to form an area polygon.');
                        return;
                    }
                    var c = centroid(draftPolyPts);
                    state.areas.push({
                        id: 'area-' + Date.now(),
                        label: 'Area ' + (state.areas.length + 1),
                        sections: [],
                        background_image: '',
                        polygon: serializePoly(draftPolyPts),
                        label_x: c.x,
                        label_y: c.y
                    });
                    isDrawingPoly = false;
                    draftPolyPts = [];
                    document.getElementById('btnStartPoly').style.display = 'inline-block';
                    document.getElementById('btnFinishPoly').style.display = 'none';
                    document.getElementById('polyHint').style.display = 'none';
                    refreshAreaDropdown();
                    selectArea(String(state.areas.length - 1));
                };

                function refreshAreaDropdown() {
                    var sel = document.getElementById('areaSelect');
                    sel.innerHTML = '<option value="">-- Select Area --</option>';
                    state.areas.forEach(function(a, i) {
                        var opt = document.createElement('option');
                        opt.value = String(i);
                        opt.textContent = a.label || a.id;
                        if (selectedAreaIdx === i) opt.selected = true;
                        sel.appendChild(opt);
                    });
                }

                window.selectArea = function(val) {
                    var bar = document.getElementById('areaEditBar');
                    if (val === '' || !state.areas[Number(val)]) {
                        selectedAreaIdx = null;
                        bar.style.display = 'none';
                        render();
                        return;
                    }
                    selectedAreaIdx = Number(val);
                    document.getElementById('areaSelect').value = String(selectedAreaIdx);
                    var area = state.areas[selectedAreaIdx];

                    bar.style.display = 'flex';
                    document.getElementById('areaLabelInput').value = area.label || '';
                    document.getElementById('areaBgInput').value = area.background_image || '';

                    var box = document.getElementById('areaSectionsCheckboxes');
                    box.innerHTML = '';
                    var sections = state.items.filter(function(it) {
                        return (it.type === 'grid' || it.type === 'table') && it.label;
                    });

                    if (!sections.length) {
                        box.innerHTML = '<span style="color:#64748b;font-size:12px;">Add seating sections in Tab 1 first.</span>';
                    } else {
                        sections.forEach(function(sec) {
                            var lbl = document.createElement('label');
                            lbl.style.cursor = 'pointer';
                            var cb = document.createElement('input');
                            cb.type = 'checkbox';
                            cb.checked = (Array.isArray(area.sections) && area.sections.indexOf(sec.label) !== -1)
                                || (sec.area_id && String(sec.area_id) === String(area.id));
                            cb.onchange = function() {
                                if (!Array.isArray(area.sections)) area.sections = [];
                                var pos = area.sections.indexOf(sec.label);
                                if (cb.checked) {
                                    if (pos === -1) area.sections.push(sec.label);
                                    sec.area_id = area.id;
                                } else {
                                    if (pos !== -1) area.sections.splice(pos, 1);
                                    if (sec.area_id && String(sec.area_id) === String(area.id)) delete sec.area_id;
                                }
                            };
                            lbl.appendChild(cb);
                            lbl.appendChild(document.createTextNode(' ' + sec.label));
                            box.appendChild(lbl);
                        });
                    }
                    render();
                };

                window.updateSelectedAreaLabel = function(val) {
                    if (selectedAreaIdx === null || !state.areas[selectedAreaIdx]) return;
                    state.areas[selectedAreaIdx].label = val;
                    refreshAreaDropdown();
                    if (activeSeatAreaIdx === selectedAreaIdx) {
                        document.getElementById('seatAreaContextLabel').textContent =
                            'Editing seating layout for "' + (val || state.areas[selectedAreaIdx].id)
                            + "'. Only this area's sections are shown; new sections are added to this area.";
                    }
                    render();
                };

                window.updateSelectedAreaBg = function(val) {
                    if (selectedAreaIdx === null || !state.areas[selectedAreaIdx]) return;
                    state.areas[selectedAreaIdx].background_image = val.trim();
                };

                window.deleteSelectedArea = function() {
                    if (selectedAreaIdx === null) return;
                    if (activeSeatAreaIdx === selectedAreaIdx) {
                        activeSeatAreaIdx = null;
                    } else if (activeSeatAreaIdx !== null && activeSeatAreaIdx > selectedAreaIdx) {
                        activeSeatAreaIdx--;
                    }
                    state.areas.splice(selectedAreaIdx, 1);
                    selectedAreaIdx = null;
                    refreshAreaDropdown();
                    selectArea('');
                };

                window.editAreaSeatLayout = function() {
                    if (selectedAreaIdx === null || !state.areas[selectedAreaIdx]) {
                        alert('Select an area before editing its seating layout.');
                        return;
                    }
                    activeSeatAreaIdx = selectedAreaIdx;
                    selectedItemIdx = null;
                    document.getElementById('itemEditBar').style.display = 'none';
                    setDesignerMode('seats');
                };

                window.backToAreaOverview = function() {
                    activeSeatAreaIdx = null;
                    selectedItemIdx = null;
                    document.getElementById('itemEditBar').style.display = 'none';
                    setDesignerMode('areas');
                    if (selectedAreaIdx !== null) {
                        selectArea(String(selectedAreaIdx));
                    }
                };

                window.saveSelectedItem = function() {
                    if (selectedItemIdx === null || !state.items[selectedItemIdx]) return;

                    var item = state.items[selectedItemIdx];
                    if (item.type === 'grid' || item.type === 'table') {
                        var seatIncrement = parseInt(document.getElementById('editItemSeatIncrement').value, 10);
                        var seatStart = parseInt(document.getElementById('editItemSeatStart').value, 10);
                        if (!Number.isInteger(seatStart) || !Number.isInteger(seatIncrement) || seatIncrement === 0) {
                            alert('Enter a whole-number starting seat and a non-zero whole-number increment.');
                            return;
                        }
                        item.start_seat_number = seatStart;
                        item.seat_increment = seatIncrement;
                    }
                    var oldLabel = item.label || '';
                    item.label = document.getElementById('editItemLabel').value.trim() || oldLabel;

                    if (item.type === 'grid') {
                        item.start_row = (document.getElementById('editItemStartRow').value || 'A')
                            .toUpperCase().replace(/[^A-Z]/g, '').slice(0, 2) || 'A';
                        item.cols = Math.max(1, Math.min(40, parseInt(document.getElementById('editItemCols').value, 10) || 1));
                        item.rows = Math.max(1, Math.min(26, parseInt(document.getElementById('editItemRows').value, 10) || 1));
                        item.angle = Math.max(-180, Math.min(180, parseFloat(document.getElementById('editItemAngle').value) || 0));
                        item.curve = Math.max(0, Math.min(120, parseFloat(document.getElementById('editItemCurve').value) || 0));
                        item.seat_type = document.getElementById('editItemSeatType').value;
                    } else if (item.type === 'table') {
                        item.seats = Math.max(1, Math.min(40, parseInt(document.getElementById('editItemTableSeats').value, 10) || 1));
                        item.seat_type = document.getElementById('editItemSeatType').value;
                    }

                    if (oldLabel !== item.label) {
                        state.areas.forEach(function(area) {
                            if (!Array.isArray(area.sections)) return;
                            area.sections = area.sections.map(function(section) {
                                return section === oldLabel ? item.label : section;
                            });
                        });
                    }

                    selectItemForEditing(selectedItemIdx);
                    render();
                };

                window.deleteSelectedItem = function() {
                    if (selectedItemIdx === null || !state.items[selectedItemIdx]) return;
                    var item = state.items[selectedItemIdx];
                    var label = item.label || '';
                    if (!confirm('Delete "' + label + '" from this venue map?')) return;

                    state.items.splice(selectedItemIdx, 1);
                    state.areas.forEach(function(area) {
                        if (Array.isArray(area.sections)) {
                            area.sections = area.sections.filter(function(section) {
                                return section !== label;
                            });
                        }
                    });
                    selectedItemIdx = null;
                    document.getElementById('itemEditBar').style.display = 'none';
                    render();
                };

                window.cancelItemEdit = function() {
                    selectedItemIdx = null;
                    document.getElementById('itemEditBar').style.display = 'none';
                    render();
                };

                // Existing Section & Table Builders
                window.addBanquetTable = function() {
                    var lbl = document.getElementById('itemLabel').value || ('Table ' + itemCounter);
                    var seats = parseInt(document.getElementById('itemCols').value, 10) || 8;
                    var seatStart = parseInt(document.getElementById('itemSeatStart').value, 10);
                    var seatIncrement = parseInt(document.getElementById('itemSeatIncrement').value, 10);
                    if (!Number.isInteger(seatStart) || !Number.isInteger(seatIncrement) || seatIncrement === 0) {
                        alert('Enter a whole-number starting seat and a non-zero whole-number increment.');
                        return;
                    }
                    var seatType = document.getElementById('itemSeatType').value;
                    var item = {
                        type: 'table',
                        label: lbl,
                        seats: seats,
                        start_seat_number: seatStart,
                        seat_increment: seatIncrement,
                        seat_type: seatType,
                        x: 160 + ((itemCounter * 45) % 520),
                        y: 220
                    };
                    assignItemToActiveArea(item);
                    state.items.push(item);
                    selectedItemIdx = null;
                    document.getElementById('itemEditBar').style.display = 'none';
                    itemCounter++;
                    document.getElementById('itemLabel').value = 'Table ' + itemCounter;
                    render();
                };

                window.addRowGrid = function() {
                    var lbl = document.getElementById('itemLabel').value || ('Section ' + itemCounter);
                    var startRow = (document.getElementById('itemStartRow').value || 'A').toUpperCase().replace(/[^A-Z]/g, '') || 'A';
                    var cols = parseInt(document.getElementById('itemCols').value, 10) || 8;
                    var seatStart = parseInt(document.getElementById('itemSeatStart').value, 10);
                    var seatIncrement = parseInt(document.getElementById('itemSeatIncrement').value, 10);
                    if (!Number.isInteger(seatStart) || !Number.isInteger(seatIncrement) || seatIncrement === 0) {
                        alert('Enter a whole-number starting seat and a non-zero whole-number increment.');
                        return;
                    }
                    var rows = parseInt(document.getElementById('itemRows').value, 10) || 4;
                    var angle = parseFloat(document.getElementById('itemAngle').value) || 0;
                    var curve = parseFloat(document.getElementById('itemCurve').value) || 0;
                    var seatType = document.getElementById('itemSeatType').value;

                    var item = {
                        type: 'grid',
                        label: lbl,
                        start_row: startRow,
                        rows: rows,
                        cols: cols,
                        start_seat_number: seatStart,
                        seat_increment: seatIncrement,
                        angle: angle,
                        curve: curve,
                        seat_type: seatType,
                        x: 450,
                        y: 160
                    };
                    assignItemToActiveArea(item);
                    state.items.push(item);
                    selectedItemIdx = null;
                    document.getElementById('itemEditBar').style.display = 'none';
                    itemCounter++;
                    document.getElementById('itemLabel').value = 'Section ' + itemCounter;
                    render();
                };

                window.addStage = function() {
                    state.items.push({
                        type: 'stage',
                        label: 'MAIN STAGE',
                        x: 450,
                        y: 45
                    });
                    selectedItemIdx = null;
                    document.getElementById('itemEditBar').style.display = 'none';
                    render();
                };

                window.clearMap = function() {
                    if (confirm('Clear all tables and sections from this venue map?')) {
                        state.items = [];
                        selectedItemIdx = null;
                        document.getElementById('itemEditBar').style.display = 'none';
                        itemCounter = 1;
                        render();
                    }
                };
                window.prepareSubmit = function() {
                    var jsonStr = JSON.stringify(state);
                    var b64 = btoa(unescape(encodeURIComponent(jsonStr)));
                    document.getElementById('layout_json_input').value = 'B64:' + b64;
                };

                render();
            })();
        </script>
<?php
    }
}
