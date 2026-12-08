/**
 * StudentTest Web Portal - Client-Side Pure-JS OMR Computer Vision Engine (v2.1 Desktop-Standard Parity)
 * Zero external libraries — runs entirely in the teacher's browser (PC, Mac, iPad, Android, iPhone)
 *
 * 100% Cross-Compatible with StudentTest Desktop (AnswerSheetGeneratorWindow & TeacherGradingWindow):
 * - Detects the 3 main bordered rectangular boxes (Header, Instruction/TestSet, Questions)
 *   using color-aware minRGB adaptive edge masking + connected components + sub-pixel line-intersection quad fitting
 * - Independently perspective-warps each box (8-DOF Homography + bilinear interpolation)
 * - Reads:
 *     1. Header Box (704x242): 5-digit Student ID + Proctor Absent (ข) & Cancel/Void (ย)
 *     2. Instruction Box (704x142): Test Set 1..6
 *     3. Question Box (704x524): 1..100 Questions (1..4 columns x 25 rows, choices 1-2-3-4)
 * - Outputs combined VConcat inspection preview image identical in clarity to Desktop OMR review!
 */
(function (global) {
    'use strict';

    var BOX_W = 704;
    var HEADER_H = 242;
    var INSTR_H = 142;
    var QUESTION_STD_H = 524;

    function buildChannels(rgba, w, h) {
        var n = w * h;
        var gray = new Uint8Array(n);
        var minRgb = new Uint8Array(n);
        for (var i = 0, p = 0; i < n; i++, p += 4) {
            var r = rgba[p];
            var g = rgba[p + 1];
            var b = rgba[p + 2];
            gray[i] = (r * 77 + g * 150 + b * 29) >> 8;
            var m = r < g ? r : g;
            minRgb[i] = m < b ? m : b;
        }
        return { gray: gray, minRgb: minRgb };
    }

    function buildIntegral(buf, w, h) {
        var stride = w + 1;
        var integ = new Float64Array(stride * (h + 1));
        for (var y = 0; y < h; y++) {
            var rowSum = 0;
            var rowOff = y * w;
            var curOff = (y + 1) * stride;
            var prevOff = y * stride;
            for (var x = 0; x < w; x++) {
                rowSum += buf[rowOff + x];
                integ[curOff + x + 1] = integ[prevOff + x + 1] + rowSum;
            }
        }
        return integ;
    }

    function adaptiveStrokeMask(buf, integ, w, h, diffThresh, maxVal, rad) {
        var stride = w + 1;
        var mask = new Uint8Array(w * h);
        for (var y = 0; y < h; y++) {
            var y0 = y - rad; if (y0 < 0) y0 = 0;
            var y1 = y + rad; if (y1 >= h) y1 = h - 1;
            var r0 = y0 * stride;
            var r1 = (y1 + 1) * stride;
            var yOff = y * w;

            for (var x = 0; x < w; x++) {
                var x0 = x - rad; if (x0 < 0) x0 = 0;
                var x1 = x + rad; if (x1 >= w) x1 = w - 1;
                var area = (x1 - x0 + 1) * (y1 - y0 + 1);
                var sum = integ[r1 + x1 + 1] - integ[r0 + x1 + 1] - integ[r1 + x0] + integ[r0 + x0];
                var mean = sum / area;
                var v = buf[yOff + x];
                if (v < mean - diffThresh && v < maxVal) {
                    mask[yOff + x] = 1;
                }
            }
        }
        return mask;
    }

    function dilate3x3(src, w, h) {
        var dst = new Uint8Array(w * h);
        for (var y = 0; y < h; y++) {
            var yOff = y * w;
            var y0 = y > 0 ? y - 1 : 0;
            var y1 = y < h - 1 ? y + 1 : h - 1;
            for (var x = 0; x < w; x++) {
                if (src[yOff + x] === 1) {
                    dst[yOff + x] = 1;
                    continue;
                }
                var x0 = x > 0 ? x - 1 : 0;
                var x1 = x < w - 1 ? x + 1 : w - 1;
                var hit = 0;
                for (var ny = y0; ny <= y1 && !hit; ny++) {
                    var nOff = ny * w;
                    for (var nx = x0; nx <= x1; nx++) {
                        if (src[nOff + nx] === 1) { hit = 1; break; }
                    }
                }
                dst[yOff + x] = hit;
            }
        }
        return dst;
    }

    /**
     * Robust 2-iteration trimmed linear regression:
     * If horizontal: fits y = a*x + b
     * If vertical:   fits x = a*y + b
     */
    function fitLineRobust(pts, horizontal) {
        if (pts.length < 4) return null;
        var cur = pts;
        var a = 0, b = 0;

        for (var iter = 0; iter < 3; iter++) {
            var n = cur.length;
            if (n < 3) break;
            var sx = 0, sy = 0, sxx = 0, sxy = 0;
            for (var i = 0; i < n; i++) {
                var u = horizontal ? cur[i].x : cur[i].y;
                var v = horizontal ? cur[i].y : cur[i].x;
                sx += u;
                sy += v;
                sxx += u * u;
                sxy += u * v;
            }
            var denom = n * sxx - sx * sx;
            if (Math.abs(denom) < 1e-9) {
                a = 0;
                b = sy / n;
            } else {
                a = (n * sxy - sx * sy) / denom;
                b = (sy - a * sx) / n;
            }

            if (iter < 2) {
                var residuals = [];
                for (var j = 0; j < pts.length; j++) {
                    var uu = horizontal ? pts[j].x : pts[j].y;
                    var vv = horizontal ? pts[j].y : pts[j].x;
                    residuals.push(Math.abs(vv - (a * uu + b)));
                }
                var sorted = residuals.slice().sort(function (p, q) { return p - q; });
                var med = sorted[Math.floor(sorted.length * 0.5)] || 0;
                var tol = Math.max(2.0, med * 2.5);
                var filtered = [];
                for (var k = 0; k < pts.length; k++) {
                    if (residuals[k] <= tol) filtered.push(pts[k]);
                }
                if (filtered.length >= 4) cur = filtered;
            }
        }

        return { a: a, b: b, horizontal: horizontal };
    }

    /**
     * Intersect horizontal line (y = aH*x + bH) with vertical line (x = aV*y + bV)
     */
    function intersectHV(lineH, lineV) {
        var denom = 1.0 - lineH.a * lineV.a;
        if (Math.abs(denom) < 1e-9) return null;
        var y = (lineH.a * lineV.b + lineH.b) / denom;
        var x = lineV.a * y + lineV.b;
        return { x: x, y: y };
    }

    /**
     * Refine a connected component into a precise 4-corner quadrilateral [TL, TR, BR, BL]
     * and verify edge coverage along all 4 sides.
     */
    function extractQuadFromComponent(labels, cid, comp, w, h) {
        var minX = comp.minX, maxX = comp.maxX, minY = comp.minY, maxY = comp.maxY;
        var bw = maxX - minX + 1;
        var bh = maxY - minY + 1;

        var tl0 = comp.tl, tr0 = comp.tr, br0 = comp.br, bl0 = comp.bl;
        var padH = Math.max(8, bh * 0.14);
        var padW = Math.max(8, bw * 0.08);

        // Helper: expected linear interpolation between two rough endpoints
        function lerpY(p1, p2, x) {
            var dx = p2.x - p1.x;
            return Math.abs(dx) < 1 ? p1.y : p1.y + (p2.y - p1.y) * ((x - p1.x) / dx);
        }
        function lerpX(p1, p2, y) {
            var dy = p2.y - p1.y;
            return Math.abs(dy) < 1 ? p1.x : p1.x + (p2.x - p1.x) * ((y - p1.y) / dy);
        }

        // Sample Top & Bottom outer boundary points
        var topPts = [];
        var botPts = [];
        var xStartT = Math.max(minX, Math.round(tl0.x + (tr0.x - tl0.x) * 0.08));
        var xEndT   = Math.min(maxX, Math.round(tl0.x + (tr0.x - tl0.x) * 0.92));
        var stepX   = Math.max(1, Math.floor((xEndT - xStartT) / 140));

        for (var x = xStartT; x <= xEndT; x += stepX) {
            var expTopY = lerpY(tl0, tr0, x);
            var yScanTop0 = Math.max(minY, Math.floor(expTopY - padH));
            var yScanTop1 = Math.min(maxY, Math.ceil(expTopY + padH));
            for (var yt = yScanTop0; yt <= yScanTop1; yt++) {
                if (labels[yt * w + x] === cid) {
                    topPts.push({ x: x, y: yt });
                    break;
                }
            }
        }

        var xStartB = Math.max(minX, Math.round(bl0.x + (br0.x - bl0.x) * 0.08));
        var xEndB   = Math.min(maxX, Math.round(bl0.x + (br0.x - bl0.x) * 0.92));
        var stepXB  = Math.max(1, Math.floor((xEndB - xStartB) / 140));

        for (var xb = xStartB; xb <= xEndB; xb += stepXB) {
            var expBotY = lerpY(bl0, br0, xb);
            var yScanBot1 = Math.min(maxY, Math.ceil(expBotY + padH));
            var yScanBot0 = Math.max(minY, Math.floor(expBotY - padH));
            for (var yb = yScanBot1; yb >= yScanBot0; yb--) {
                if (labels[yb * w + xb] === cid) {
                    botPts.push({ x: xb, y: yb });
                    break;
                }
            }
        }

        // Sample Left & Right outer boundary points
        var leftPts = [];
        var rightPts = [];
        var yStartL = Math.max(minY, Math.round(tl0.y + (bl0.y - tl0.y) * 0.10));
        var yEndL   = Math.min(maxY, Math.round(tl0.y + (bl0.y - tl0.y) * 0.90));
        var stepYL  = Math.max(1, Math.floor((yEndL - yStartL) / 120));

        for (var yl = yStartL; yl <= yEndL; yl += stepYL) {
            var expLeftX = lerpX(tl0, bl0, yl);
            var xScanL0 = Math.max(minX, Math.floor(expLeftX - padW));
            var xScanL1 = Math.min(maxX, Math.ceil(expLeftX + padW));
            var rowOffL = yl * w;
            for (var xl = xScanL0; xl <= xScanL1; xl++) {
                if (labels[rowOffL + xl] === cid) {
                    leftPts.push({ x: xl, y: yl });
                    break;
                }
            }
        }

        var yStartR = Math.max(minY, Math.round(tr0.y + (br0.y - tr0.y) * 0.10));
        var yEndR   = Math.min(maxY, Math.round(tr0.y + (br0.y - tr0.y) * 0.90));
        var stepYR  = Math.max(1, Math.floor((yEndR - yStartR) / 120));

        for (var yr = yStartR; yr <= yEndR; yr += stepYR) {
            var expRightX = lerpX(tr0, br0, yr);
            var xScanR1 = Math.min(maxX, Math.ceil(expRightX + padW));
            var xScanR0 = Math.max(minX, Math.floor(expRightX - padW));
            var rowOffR = yr * w;
            for (var xr = xScanR1; xr >= xScanR0; xr--) {
                if (labels[rowOffR + xr] === cid) {
                    rightPts.push({ x: xr, y: yr });
                    break;
                }
            }
        }

        var lineT = fitLineRobust(topPts, true);
        var lineB = fitLineRobust(botPts, true);
        var lineL = fitLineRobust(leftPts, false);
        var lineR = fitLineRobust(rightPts, false);
        if (!lineT || !lineB || !lineL || !lineR) return null;

        var TL = intersectHV(lineT, lineL);
        var TR = intersectHV(lineT, lineR);
        var BR = intersectHV(lineB, lineR);
        var BL = intersectHV(lineB, lineL);
        if (!TL || !TR || !BR || !BL) return null;

        // Sanity checks on fitted quad dimensions & convexity
        var topW = Math.hypot(TR.x - TL.x, TR.y - TL.y);
        var botW = Math.hypot(BR.x - BL.x, BR.y - BL.y);
        var leftH = Math.hypot(BL.x - TL.x, BL.y - TL.y);
        var rightH = Math.hypot(BR.x - TR.x, BR.y - TR.y);

        if (topW < w * 0.34 || botW < w * 0.34 || leftH < h * 0.05 || rightH < h * 0.05) return null;
        if (Math.max(topW, botW) / Math.min(topW, botW) > 1.30) return null;
        if (Math.max(leftH, rightH) / Math.min(leftH, rightH) > 1.30) return null;

        // Verify edge coverage along all 4 sides of the fitted quad (ensures it's a real bordered rectangle!)
        var sides = [[TL, TR], [TR, BR], [BR, BL], [BL, TL]];
        var minSideCov = 1.0;
        var sumCov = 0;
        var tolR = 4;

        for (var si = 0; si < 4; si++) {
            var pA = sides[si][0], pB = sides[si][1];
            var samples = 48;
            var hits = 0;
            for (var k = 2; k <= samples - 2; k++) {
                var t = k / samples;
                var sx = Math.round(pA.x + (pB.x - pA.x) * t);
                var sy = Math.round(pA.y + (pB.y - pA.y) * t);
                var found = false;
                for (var dy = -tolR; dy <= tolR && !found; dy++) {
                    var yy = sy + dy;
                    if (yy < 0 || yy >= h) continue;
                    var rOff = yy * w;
                    for (var dx = -tolR; dx <= tolR; dx++) {
                        var xx = sx + dx;
                        if (xx >= 0 && xx < w && labels[rOff + xx] === cid) {
                            found = true;
                            break;
                        }
                    }
                }
                if (found) hits++;
            }
            var cov = hits / (samples - 3);
            if (cov < minSideCov) minSideCov = cov;
            sumCov += cov;
        }

        var avgCov = sumCov / 4.0;
        if (minSideCov < 0.68 || avgCov < 0.78) return null;

        var avgW = (topW + botW) * 0.5;
        var avgH = (leftH + rightH) * 0.5;
        var cx = (TL.x + TR.x + BR.x + BL.x) * 0.25;
        var cy = (TL.y + TR.y + BR.y + BL.y) * 0.25;

        return {
            pts: [TL, TR, BR, BL],
            avgW: avgW,
            avgH: avgH,
            ratio: avgW / avgH,
            cx: cx,
            cy: cy,
            minY: Math.min(TL.y, TR.y),
            maxY: Math.max(BL.y, BR.y),
            coverage: avgCov,
            area: avgW * avgH
        };
    }

    /**
     * Detect the 3 Desktop-Standard bordered boxes: [headerBox, instrBox, questionBox]
     */
    function findThreeBoxesPass(minRgb, integ, w, h, diffThresh, maxVal, dilatePasses) {
        var rad = Math.max(8, Math.round(Math.min(w, h) * 0.016));
        var mask = adaptiveStrokeMask(minRgb, integ, w, h, diffThresh, maxVal, rad);
        for (var dp = 0; dp < dilatePasses; dp++) {
            mask = dilate3x3(mask, w, h);
        }

        var n = w * h;
        var labels = new Int32Array(n);
        var queue = new Int32Array(n);
        var compId = 0;
        var candidates = [];

        var minBw = w * 0.35;
        var minBh = h * 0.052;
        var maxBh = h * 0.68;
        var minBoxArea = n * 0.022;

        for (var y = 1; y < h - 1; y++) {
            var rowOff = y * w;
            for (var x = 1; x < w - 1; x++) {
                var idx = rowOff + x;
                if (mask[idx] !== 1 || labels[idx] !== 0) continue;

                compId++;
                var head = 0, tail = 0;
                queue[tail++] = idx;
                labels[idx] = compId;

                var cnt = 0;
                var minX = x, maxX = x, minY = y, maxY = y;
                var minSum = x + y, maxSum = x + y, minDiff = x - y, maxDiff = x - y;
                var tl = { x: x, y: y }, br = { x: x, y: y }, bl = { x: x, y: y }, tr = { x: x, y: y };

                while (head < tail) {
                    var cur = queue[head++];
                    var cy = (cur / w) | 0;
                    var cx = cur - cy * w;
                    cnt++;

                    if (cx < minX) minX = cx;
                    if (cx > maxX) maxX = cx;
                    if (cy < minY) minY = cy;
                    if (cy > maxY) maxY = cy;

                    var s = cx + cy;
                    var d = cx - cy;
                    if (s < minSum) { minSum = s; tl.x = cx; tl.y = cy; }
                    if (s > maxSum) { maxSum = s; br.x = cx; br.y = cy; }
                    if (d > maxDiff) { maxDiff = d; tr.x = cx; tr.y = cy; }
                    if (d < minDiff) { minDiff = d; bl.x = cx; bl.y = cy; }

                    // 8-neighborhood expansion
                    var yA = cy > 0 ? cy - 1 : 0;
                    var yB = cy < h - 1 ? cy + 1 : h - 1;
                    var xA = cx > 0 ? cx - 1 : 0;
                    var xB = cx < w - 1 ? cx + 1 : w - 1;
                    for (var ny = yA; ny <= yB; ny++) {
                        var nOff = ny * w;
                        for (var nx = xA; nx <= xB; nx++) {
                            var ni = nOff + nx;
                            if (mask[ni] === 1 && labels[ni] === 0) {
                                labels[ni] = compId;
                                queue[tail++] = ni;
                            }
                        }
                    }
                }

                var bw = maxX - minX + 1;
                var bh = maxY - minY + 1;
                if (bw >= minBw && bh >= minBh && bh <= maxBh && (bw * bh) >= minBoxArea && cnt >= (bw + bh)) {
                    candidates.push({
                        cid: compId,
                        cnt: cnt,
                        minX: minX, maxX: maxX, minY: minY, maxY: maxY,
                        tl: tl, tr: tr, br: br, bl: bl
                    });
                }
            }
        }

        // Extract refined quads & deduplicate by vertical center
        var quads = [];
        for (var ci = 0; ci < candidates.length; ci++) {
            var q = extractQuadFromComponent(labels, candidates[ci].cid, candidates[ci], w, h);
            if (!q) continue;

            var dupIdx = -1;
            var yDupTol = Math.max(22, h * 0.032);
            for (var qi = 0; qi < quads.length; qi++) {
                if (Math.abs(quads[qi].cy - q.cy) < yDupTol) {
                    dupIdx = qi;
                    break;
                }
            }
            if (dupIdx >= 0) {
                if (q.area > quads[dupIdx].area) quads[dupIdx] = q;
            } else {
                quads.push(q);
            }
        }

        if (quads.length < 3) return null;

        quads.sort(function (a, b) { return a.cy - b.cy; });

        // Choose best vertically stacked triplet matching Desktop's 3-box proportions:
        // Box 0 (Header):   ratio ~ 704/242 = 2.91
        // Box 1 (Instr):    ratio ~ 704/142 = 4.96
        // Box 2 (Question): ratio ~ 704/524 = 1.34 (up to ~3.2 for old Desktop <25Q)
        var bestTriplet = null;
        var bestScore = -1e9;

        for (var i = 0; i < quads.length - 2; i++) {
            for (var j = i + 1; j < quads.length - 1; j++) {
                for (var k = j + 1; k < quads.length; k++) {
                    var b0 = quads[i], b1 = quads[j], b2 = quads[k];
                    // Must not overlap vertically (compare matching left & right edges so tilted sheets up to 30deg pass!)
                    var b0BL = b0.pts[3], b0BR = b0.pts[2];
                    var b1TL = b1.pts[0], b1TR = b1.pts[1], b1BL = b1.pts[3], b1BR = b1.pts[2];
                    var b2TL = b2.pts[0], b2TR = b2.pts[1];
                    if (b0BL.y > b1TL.y + 12 || b0BR.y > b1TR.y + 12) continue;
                    if (b1BL.y > b2TL.y + 12 || b1BR.y > b2TR.y + 12) continue;

                    var minW = Math.min(b0.avgW, b1.avgW, b2.avgW);
                    var maxW = Math.max(b0.avgW, b1.avgW, b2.avgW);
                    if (maxW / minW > 1.24) continue;

                    var avgW = (b0.avgW + b1.avgW + b2.avgW) / 3.0;
                    // Rotation-invariant horizontal alignment: project box centers onto b2's top-edge unit vector
                    var ex = b2.pts[1].x - b2.pts[0].x;
                    var ey = b2.pts[1].y - b2.pts[0].y;
                    var elen = Math.hypot(ex, ey) || 1;
                    var ux = ex / elen, uy = ey / elen;
                    var p0 = b0.cx * ux + b0.cy * uy;
                    var p1 = b1.cx * ux + b1.cy * uy;
                    var p2 = b2.cx * ux + b2.cy * uy;
                    var maxAxisDiff = Math.max(
                        Math.abs(p0 - p1),
                        Math.abs(p1 - p2),
                        Math.abs(p0 - p2)
                    );
                    if (maxAxisDiff > avgW * 0.14) continue;

                    // Verify approximate relative ratios
                    if (b0.ratio < 1.8 || b0.ratio > 4.4) continue;
                    if (b1.ratio < 3.0 || b1.ratio > 7.2) continue;
                    if (b2.ratio < 0.85 || b2.ratio > 4.5) continue;

                    var widthScore = 1.0 - (maxW - minW) / avgW;
                    var alignScore = 1.0 - (maxAxisDiff / avgW);
                    var covScore = (b0.coverage + b1.coverage + b2.coverage) / 3.0;
                    var ratioPenalty =
                        Math.abs(Math.log(b0.ratio / 2.91)) +
                        Math.abs(Math.log(b1.ratio / 4.96)) +
                        Math.min(Math.abs(Math.log(b2.ratio / 1.34)), 0.6);

                    var totalScore = widthScore * 3.0 + alignScore * 2.5 + covScore * 3.0 - ratioPenalty * 1.6;
                    if (totalScore > bestScore) {
                        bestScore = totalScore;
                        bestTriplet = [b0, b1, b2];
                    }
                }
            }
        }

        return bestTriplet;
    }

    function detectThreeBoxes(minRgb, w, h) {
        var integ = buildIntegral(minRgb, w, h);
        // Pass 1: Crisp standard threshold with 1-pass 3x3 dilation
        var boxes = findThreeBoxesPass(minRgb, integ, w, h, 18, 195, 1);
        if (boxes) return boxes;
        // Pass 2: Softer threshold for faint photocopies or low-contrast lighting
        boxes = findThreeBoxesPass(minRgb, integ, w, h, 11, 215, 2);
        if (boxes) return boxes;
        // Pass 3: High-contrast fallback without dilation (handles very small/tight scans)
        return findThreeBoxesPass(minRgb, integ, w, h, 24, 185, 0);
    }

    /**
     * Solve 8x8 linear system (Gaussian elimination with partial pivoting) for Projective Homography
     * Maps rectified destination (u, v) in [0..dstW] x [0..dstH] -> source image (sx, sy)
     */
    function computeHomography(srcPts, dstW, dstH) {
        var dstPts = [
            { x: 0, y: 0 },
            { x: dstW - 1, y: 0 },
            { x: dstW - 1, y: dstH - 1 },
            { x: 0, y: dstH - 1 }
        ];

        var A = [];
        var b = [];
        for (var i = 0; i < 4; i++) {
            var u = dstPts[i].x, v = dstPts[i].y;
            var x = srcPts[i].x, y = srcPts[i].y;
            A.push([u, v, 1, 0, 0, 0, -x * u, -x * v]);
            b.push(x);
            A.push([0, 0, 0, u, v, 1, -y * u, -y * v]);
            b.push(y);
        }

        var n = 8;
        for (var col = 0; col < n; col++) {
            var pivotRow = col;
            var maxVal = Math.abs(A[col][col]);
            for (var r = col + 1; r < n; r++) {
                var val = Math.abs(A[r][col]);
                if (val > maxVal) { maxVal = val; pivotRow = r; }
            }
            if (maxVal < 1e-12) return null;

            if (pivotRow !== col) {
                var tmpA = A[col]; A[col] = A[pivotRow]; A[pivotRow] = tmpA;
                var tmpB = b[col]; b[col] = b[pivotRow]; b[pivotRow] = tmpB;
            }

            var diagVal = A[col][col];
            for (var c = col; c < n; c++) A[col][c] /= diagVal;
            b[col] /= diagVal;

            for (var r2 = 0; r2 < n; r2++) {
                if (r2 === col) continue;
                var f = A[r2][col];
                if (f === 0) continue;
                for (var c2 = col; c2 < n; c2++) A[r2][c2] -= f * A[col][c2];
                b[r2] -= f * b[col];
            }
        }

        return [b[0], b[1], b[2], b[3], b[4], b[5], b[6], b[7], 1.0];
    }

    /**
     * Bilinear perspective warp of a single detected box into a crisp dstW x dstH Canvas + Grayscale buffer
     */
    function warpBox(srcRgba, srcW, srcH, srcPts, dstW, dstH) {
        var H = computeHomography(srcPts, dstW, dstH);
        if (!H) return null;

        var outCanvas = document.createElement('canvas');
        outCanvas.width = dstW;
        outCanvas.height = dstH;
        var ctx = outCanvas.getContext('2d');
        var outImg = ctx.createImageData(dstW, dstH);
        var dst = outImg.data;
        var gray = new Uint8Array(dstW * dstH);

        var h0 = H[0], h1 = H[1], h2 = H[2];
        var h3 = H[3], h4 = H[4], h5 = H[5];
        var h6 = H[6], h7 = H[7], h8 = H[8];

        var maxX = srcW - 2;
        var maxY = srcH - 2;

        for (var v = 0; v < dstH; v++) {
            var rowIdx = v * dstW;
            var numX0 = h1 * v + h2;
            var numY0 = h4 * v + h5;
            var den0 = h7 * v + h8;

            for (var u = 0; u < dstW; u++) {
                var denom = h6 * u + den0;
                var sx = (h0 * u + numX0) / denom;
                var sy = (h3 * u + numY0) / denom;
                var oOff = (rowIdx + u) * 4;

                if (sx >= 0 && sy >= 0 && sx <= maxX && sy <= maxY) {
                    var x0 = sx | 0;
                    var y0 = sy | 0;
                    var fx = sx - x0;
                    var fy = sy - y0;
                    var ifx = 1 - fx;
                    var ify = 1 - fy;

                    var i00 = (y0 * srcW + x0) * 4;
                    var i10 = i00 + 4;
                    var i01 = i00 + srcW * 4;
                    var i11 = i01 + 4;

                    var w00 = ifx * ify, w10 = fx * ify, w01 = ifx * fy, w11 = fx * fy;
                    var rVal = (srcRgba[i00] * w00 + srcRgba[i10] * w10 + srcRgba[i01] * w01 + srcRgba[i11] * w11) | 0;
                    var gVal = (srcRgba[i00 + 1] * w00 + srcRgba[i10 + 1] * w10 + srcRgba[i01 + 1] * w01 + srcRgba[i11 + 1] * w11) | 0;
                    var bVal = (srcRgba[i00 + 2] * w00 + srcRgba[i10 + 2] * w10 + srcRgba[i01 + 2] * w01 + srcRgba[i11 + 2] * w11) | 0;

                    dst[oOff] = rVal;
                    dst[oOff + 1] = gVal;
                    dst[oOff + 2] = bVal;
                    dst[oOff + 3] = 255;
                    gray[rowIdx + u] = (rVal * 77 + gVal * 150 + bVal * 29) >> 8;
                } else {
                    dst[oOff] = 255; dst[oOff + 1] = 255; dst[oOff + 2] = 255; dst[oOff + 3] = 255;
                    gray[rowIdx + u] = 255;
                }
            }
        }

        ctx.putImageData(outImg, 0, 0);
        return { canvas: outCanvas, ctx: ctx, gray: gray, width: dstW, height: dstH };
    }

    /**
     * Local-contrast bubble fill sampler:
     * Compares inner core disk (0..0.64*r) against local 75th-percentile paper-white ring (1.28*r..1.72*r)
     */
    function sampleBubble(gray, bw, bh, cx, cy, r) {
        var rIn2 = (r * 0.64) * (r * 0.64);
        var rBgMin2 = (r * 1.28) * (r * 1.28);
        var rBgMax2 = (r * 1.72) * (r * 1.72);
        var lim = Math.ceil(r * 1.78);

        var inSum = 0, inCnt = 0;
        var bgVals = [];

        var xMin = Math.max(0, Math.floor(cx - lim));
        var xMax = Math.min(bw - 1, Math.ceil(cx + lim));
        var yMin = Math.max(0, Math.floor(cy - lim));
        var yMax = Math.min(bh - 1, Math.ceil(cy + lim));

        for (var y = yMin; y <= yMax; y++) {
            var dy = y - cy;
            var dy2 = dy * dy;
            var rowOff = y * bw;
            for (var x = xMin; x <= xMax; x++) {
                var dx = x - cx;
                var d2 = dx * dx + dy2;
                if (d2 <= rIn2) {
                    inSum += gray[rowOff + x];
                    inCnt++;
                } else if (d2 >= rBgMin2 && d2 <= rBgMax2) {
                    bgVals.push(gray[rowOff + x]);
                }
            }
        }

        if (inCnt === 0) return 0;
        var innerMean = inSum / inCnt;

        var paperWhite = 235;
        if (bgVals.length > 0) {
            bgVals.sort(function (a, b) { return a - b; });
            paperWhite = bgVals[Math.floor(bgVals.length * 0.75)];
        }
        if (paperWhite < 80) paperWhite = 80;

        var fill = (paperWhite - innerMean) / paperWhite;
        return fill < 0 ? 0 : fill;
    }

    function drawCircle(ctx, x, y, r, color, lineWidth, fillRgba) {
        ctx.save();
        ctx.beginPath();
        ctx.arc(x, y, r, 0, Math.PI * 2);
        if (fillRgba) {
            ctx.fillStyle = fillRgba;
            ctx.fill();
        }
        ctx.lineWidth = lineWidth || 2.5;
        ctx.strokeStyle = color;
        ctx.stroke();
        ctx.restore();
    }

    /**
     * Main entry point: scan HTMLImageElement / HTMLCanvasElement / HTMLVideoElement
     * options = { totalQuestions: 10, sheetQuestions: 50, threshold: 0.28, answerKeys: { 1: [1,3,2...], ... } }
     * - totalQuestions: number of actual exam questions to grade (1..100)
     * - sheetQuestions: optional printed sheet template size (e.g. 20/50/80/100) to determine 1..4 column layout
     */
    function scanSheet(sourceEl, options) {
        var opts = options || {};
        var totalQ = Math.max(1, Math.min(100, parseInt(opts.totalQuestions, 10) || 50));
        var sheetQ = Math.max(totalQ, Math.min(100, parseInt(opts.sheetQuestions, 10) || totalQ));
        var threshold = (typeof opts.threshold === 'number') ? opts.threshold : 0.28;
        var answerKeys = opts.answerKeys || {};

        var rawW = sourceEl.videoWidth || sourceEl.naturalWidth || sourceEl.width;
        var rawH = sourceEl.videoHeight || sourceEl.naturalHeight || sourceEl.height;
        if (!rawW || !rawH) {
            return { ok: false, error: 'ไม่สามารถอ่านขนาดภาพได้' };
        }

        // Normalize working resolution (max side 1400px for crisp borders + fast processing)
        var scale = Math.min(1.0, 1400 / Math.max(rawW, rawH));
        var w = Math.max(1, Math.round(rawW * scale));
        var h = Math.max(1, Math.round(rawH * scale));

        var srcCanvas = document.createElement('canvas');
        srcCanvas.width = w;
        srcCanvas.height = h;
        var srcCtx = srcCanvas.getContext('2d', { willReadFrequently: true });
        srcCtx.drawImage(sourceEl, 0, 0, w, h);
        var imgData = srcCtx.getImageData(0, 0, w, h);
        var ch = buildChannels(imgData.data, w, h);

        // Detect the 3 Desktop-Standard bordered boxes: [Header, Instruction, Question]
        var boxes = detectThreeBoxes(ch.minRgb, w, h);
        if (!boxes) {
            return {
                ok: false,
                error: 'ตรวจไม่พบกรอบตารางครบทั้ง 3 ส่วน (หัวกระดาษ, คำแนะนำ/ชุดข้อสอบ, กรอบคำตอบ) กรุณาถ่ายภาพให้เห็นกรอบตารางมาตรฐานทั้ง 3 ส่วนชัดเจนครบทั้งแผ่น'
            };
        }

        var headerBox = boxes[0];
        var instrBox = boxes[1];
        var questionBox = boxes[2];

        // Support BOTH fixed-height 25-row Question Box (standard) AND legacy Desktop <25Q compact box
        var effectiveRows = 25;
        if (sheetQ < 25) {
            var expectedStdRatio = BOX_W / QUESTION_STD_H; // 1.344
            var expectedCompactH = 24 + sheetQ * 20;
            var expectedCompactRatio = BOX_W / expectedCompactH;
            if (Math.abs(questionBox.ratio - expectedCompactRatio) < Math.abs(questionBox.ratio - expectedStdRatio)) {
                effectiveRows = sheetQ;
            }
        }
        var qBoxH = 24 + effectiveRows * 20;

        var hWarp = warpBox(imgData.data, w, h, headerBox.pts, BOX_W, HEADER_H);
        var iWarp = warpBox(imgData.data, w, h, instrBox.pts, BOX_W, INSTR_H);
        var qWarp = warpBox(imgData.data, w, h, questionBox.pts, BOX_W, qBoxH);
        if (!hWarp || !iWarp || !qWarp) {
            return { ok: false, error: 'ไม่สามารถปรับมุมมองของกรอบตารางได้ กรุณาลองถ่ายภาพใหม่ให้ตรงมากขึ้น' };
        }

        // =====================================================================
        // 1. HEADER BOX (704 x 242): Proctor Absent (ข) / Cancel (ย) + 5-Digit Student ID
        // =====================================================================
        var statusCx = BOX_W * 0.094;          // 66.2
        var absentCy = HEADER_H * 0.510;       // 123.4
        var cancelCy = HEADER_H * 0.860;       // 208.1

        var absentFill = sampleBubble(hWarp.gray, BOX_W, HEADER_H, statusCx, absentCy, 8);
        var voidFill   = sampleBubble(hWarp.gray, BOX_W, HEADER_H, statusCx, cancelCy, 8);
        var isAbsent   = absentFill >= threshold;
        var isVoid     = voidFill >= threshold;

        drawCircle(hWarp.ctx, statusCx, absentCy, 10, isAbsent ? '#D97706' : 'rgba(148,163,184,0.65)', isAbsent ? 3 : 1.2, isAbsent ? 'rgba(217,119,6,0.25)' : null);
        drawCircle(hWarp.ctx, statusCx, cancelCy, 10, isVoid ? '#DC2626' : 'rgba(148,163,184,0.65)', isVoid ? 3 : 1.2, isVoid ? 'rgba(220,38,38,0.25)' : null);

        // 5-Digit Student ID Grid (Right column: x = 704*0.7294 .. 704, 12 rows x 20.17)
        var idStartX = BOX_W * 0.7294;
        var idColW   = (BOX_W * 0.2706) / 5.0;
        var idRowH   = HEADER_H / 12.0;

        var idDigits = [];
        for (var d = 0; d < 5; d++) {
            var dcx = idStartX + (d + 0.5) * idColW;
            var bestV = -1;
            var bestSc = 0;
            var secondSc = 0;
            var markedInCol = 0;

            for (var r = 0; r <= 9; r++) {
                var dcy = (r + 2.5) * idRowH;
                var sc = sampleBubble(hWarp.gray, BOX_W, HEADER_H, dcx, dcy, 8);
                if (sc >= threshold) markedInCol++;
                if (sc > bestSc) {
                    secondSc = bestSc;
                    bestSc = sc;
                    bestV = r;
                } else if (sc > secondSc) {
                    secondSc = sc;
                }
            }

            if (bestV >= 0 && bestSc >= threshold && (markedInCol === 1 || (bestSc - secondSc) >= 0.14)) {
                idDigits.push(String(bestV));
                drawCircle(hWarp.ctx, dcx, (bestV + 2.5) * idRowH, 9.5, '#0284C7', 2.6, 'rgba(2,132,199,0.24)');
            } else {
                idDigits.push('?');
            }
        }
        var studentId = idDigits.join('');

        // =====================================================================
        // 2. INSTRUCTION BOX (704 x 142): Test Set 1..6
        // =====================================================================
        var setStartX = BOX_W * 0.328;
        var setGap    = BOX_W * 0.104;
        var setCy     = INSTR_H * 0.919; // 130.5 (exact match to both Web SVG 130.5 & Desktop WPF 131.0)

        var markedSets = [];
        for (var s = 0; s < 6; s++) {
            var scx = setStartX + s * setGap;
            // Sample at exact center (and check ±1.5px vertical for Desktop WPF slight variance)
            var sVal = Math.max(
                sampleBubble(iWarp.gray, BOX_W, INSTR_H, scx, setCy, 8),
                sampleBubble(iWarp.gray, BOX_W, INSTR_H, scx, setCy - 1.5, 8)
            );
            if (sVal >= threshold) {
                markedSets.push({ setNo: s + 1, fill: sVal, x: scx, y: setCy });
            } else {
                drawCircle(iWarp.ctx, scx, setCy, 9, 'rgba(148,163,184,0.5)', 1.1);
            }
        }

        var detectedSet = 0;
        var multiSetMarked = false;
        if (markedSets.length === 1) {
            detectedSet = markedSets[0].setNo;
            drawCircle(iWarp.ctx, markedSets[0].x, markedSets[0].y, 10, '#0284C7', 2.8, 'rgba(2,132,199,0.24)');
        } else if (markedSets.length > 1) {
            markedSets.sort(function (a, b) { return b.fill - a.fill; });
            if (markedSets[0].fill >= markedSets[1].fill + 0.22 && markedSets[1].fill < threshold + 0.08) {
                detectedSet = markedSets[0].setNo;
                drawCircle(iWarp.ctx, markedSets[0].x, markedSets[0].y, 10, '#0284C7', 2.8, 'rgba(2,132,199,0.24)');
            } else {
                multiSetMarked = true;
                for (var ms = 0; ms < markedSets.length; ms++) {
                    drawCircle(iWarp.ctx, markedSets[ms].x, markedSets[ms].y, 10, '#EA580C', 2.8, 'rgba(234,88,12,0.24)');
                }
            }
        }

        // Resolve active answer key
        var usedSet = detectedSet;
        var setFallbackUsed = false;
        if (!multiSetMarked && !answerKeys[usedSet]) {
            var availKeys = Object.keys(answerKeys);
            if (availKeys.length > 0) {
                usedSet = parseInt(availKeys[0], 10);
                setFallbackUsed = true;
            }
        }
        var activeKey = [];
        if (!multiSetMarked && answerKeys[usedSet]) {
            var rawKey = answerKeys[usedSet];
            if (Array.isArray(rawKey)) {
                activeKey = rawKey;
            } else if (typeof rawKey === 'object') {
                activeKey = Object.keys(rawKey)
                    .sort(function (a, b) { return parseInt(a, 10) - parseInt(b, 10); })
                    .map(function (k) { return rawKey[k]; });
            }
        }

        // =====================================================================
        // 3. QUESTION BOX (704 x qBoxH): 1..100 Questions (25/col, 1..4 cols, Choices 1-2-3-4)
        //    Column count follows printed sheet size (sheetQ), grading checks 1..totalQ
        // =====================================================================
        var itemsPerCol = 25;
        var totalCols = Math.max(1, Math.ceil(sheetQ / itemsPerCol));
        var colW = 680.0 / totalCols;

        var answers = [];
        var correctCount = 0;
        var wrongCount = 0;
        var blankCount = 0;
        var multiCount = 0;
        var unkeyedCount = 0;

        for (var q = 0; q < totalQ; q++) {
            var col = Math.floor(q / itemsPerCol);
            var row = q % itemsPerCol;
            var qcy = 22.0 + (row * 20.0) + 10.0; // 32, 52, ..., 512
            var bx = 62.0 + (col * colW);         // 12 + col*colW + 5 + 31 + 14

            var marked = [];
            for (var c = 0; c < 4; c++) {
                var qcx = bx + (c * 28.0);
                var val = sampleBubble(qWarp.gray, BOX_W, qBoxH, qcx, qcy, 8);
                if (val >= threshold) {
                    marked.push({ choice: c + 1, fill: val, x: qcx, y: qcy });
                }
            }

            if (marked.length > 1) {
                marked.sort(function (a, b) { return b.fill - a.fill; });
                if (marked[0].fill >= marked[1].fill + 0.22 && marked[1].fill < threshold + 0.08) {
                    marked = [marked[0]];
                }
            }

            var expected = (q < activeKey.length) ? parseInt(activeKey[q], 10) : 0;
            var status = 'blank';
            var chosen = 0;

            if (marked.length === 0) {
                blankCount++;
                status = 'blank';
                if (expected >= 1 && expected <= 4) {
                    drawCircle(qWarp.ctx, bx + (expected - 1) * 28.0, qcy, 9.5, '#D97706', 2.2, 'rgba(217,119,6,0.14)');
                }
            } else if (marked.length > 1) {
                multiCount++;
                status = 'multi';
                for (var mi = 0; mi < marked.length; mi++) {
                    drawCircle(qWarp.ctx, marked[mi].x, marked[mi].y, 9.5, '#EA580C', 2.6, 'rgba(234,88,12,0.24)');
                }
                if (expected >= 1 && expected <= 4) {
                    drawCircle(qWarp.ctx, bx + (expected - 1) * 28.0, qcy, 3.8, '#2563EB', 2, '#2563EB');
                }
            } else {
                chosen = marked[0].choice;
                if (expected > 0) {
                    if (chosen === expected) {
                        correctCount++;
                        status = 'correct';
                        drawCircle(qWarp.ctx, marked[0].x, marked[0].y, 9.8, '#16A34A', 2.8, 'rgba(22,163,74,0.24)');
                    } else {
                        wrongCount++;
                        status = 'wrong';
                        drawCircle(qWarp.ctx, marked[0].x, marked[0].y, 9.8, '#DC2626', 2.8, 'rgba(220,38,38,0.24)');
                        drawCircle(qWarp.ctx, bx + (expected - 1) * 28.0, qcy, 9.0, '#2563EB', 2.2, 'rgba(37,99,235,0.18)');
                    }
                } else {
                    unkeyedCount++;
                    status = 'marked';
                    drawCircle(qWarp.ctx, marked[0].x, marked[0].y, 9.5, '#0284C7', 2.4);
                }
            }

            answers.push({
                q: q + 1,
                chosen: chosen,
                expected: expected,
                status: status
            });
        }

        // Combine the 3 annotated warped boxes vertically (VConcat — matching Desktop review output)
        var gap = 8;
        var outCanvas = document.createElement('canvas');
        outCanvas.width = BOX_W;
        outCanvas.height = HEADER_H + gap + INSTR_H + gap + qBoxH;
        var outCtx = outCanvas.getContext('2d');
        outCtx.fillStyle = '#CBD5E1';
        outCtx.fillRect(0, 0, outCanvas.width, outCanvas.height);
        outCtx.drawImage(hWarp.canvas, 0, 0);
        outCtx.drawImage(iWarp.canvas, 0, HEADER_H + gap);
        outCtx.drawImage(qWarp.canvas, 0, HEADER_H + gap + INSTR_H + gap);

        var finalScore = (isAbsent || isVoid || multiSetMarked) ? 0 : correctCount;

        return {
            ok: true,
            studentId: studentId,
            detectedSet: detectedSet,
            usedSet: usedSet,
            multiSetMarked: multiSetMarked,
            setFallbackUsed: setFallbackUsed,
            isAbsent: isAbsent,
            isVoid: isVoid,
            score: finalScore,
            totalQuestions: totalQ,
            correctCount: correctCount,
            wrongCount: wrongCount,
            blankCount: blankCount,
            multiCount: multiCount,
            unkeyedCount: unkeyedCount,
            answers: answers,
            previewDataUrl: outCanvas.toDataURL('image/jpeg', 0.88)
        };
    }

    global.StOmrEngine = {
        scanSheet: scanSheet,
        BOX_W: BOX_W,
        HEADER_H: HEADER_H,
        INSTR_H: INSTR_H,
        QUESTION_STD_H: QUESTION_STD_H
    };
})(window);
