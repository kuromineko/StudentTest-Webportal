/**
 * StudentTest Web Portal - Client-Side Pure-JS OMR Computer Vision Engine
 * Zero external libraries — runs entirely in the teacher's browser (PC, Mac, iPad, Android, iPhone)
 * Geometry contract matches includes/omr_sheet.php (1000 x 1400 fiducial-center space).
 */
(function (global) {
    'use strict';

    var RECT_W = 1000;
    var RECT_H = 1400;

    function buildGrayscale(rgba, w, h) {
        var gray = new Uint8Array(w * h);
        for (var i = 0, p = 0; i < gray.length; i++, p += 4) {
            gray[i] = (rgba[p] * 77 + rgba[p + 1] * 150 + rgba[p + 2] * 29) >> 8;
        }
        return gray;
    }

    function buildIntegral(gray, w, h) {
        var stride = w + 1;
        var integ = new Float64Array(stride * (h + 1));
        for (var y = 0; y < h; y++) {
            var rowSum = 0;
            var rowOff = y * w;
            var curOff = (y + 1) * stride;
            var prevOff = y * stride;
            for (var x = 0; x < w; x++) {
                rowSum += gray[rowOff + x];
                integ[curOff + x + 1] = integ[prevOff + x + 1] + rowSum;
            }
        }
        return integ;
    }

    function adaptiveDarkMask(gray, integ, w, h) {
        var stride = w + 1;
        var rad = Math.max(12, Math.round(Math.min(w, h) * 0.032));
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
                var g = gray[yOff + x];
                if (g < mean - 22 && g < 165) {
                    mask[yOff + x] = 1;
                }
            }
        }
        return mask;
    }

    /**
     * Find the 4 solid-black corner registration squares (TL, TR, BR, BL)
     */
    function detectCorners(gray, w, h) {
        var integ = buildIntegral(gray, w, h);
        var mask = adaptiveDarkMask(gray, integ, w, h);
        var visited = new Uint8Array(w * h);
        var imgArea = w * h;
        var minArea = Math.max(25, imgArea * 0.00014);
        var maxArea = imgArea * 0.022;

        // Corner search zones (outer 38% x 38% of each corner)
        var zones = [
            { name: 'TL', x0: 0, x1: Math.floor(w * 0.38), y0: 0, y1: Math.floor(h * 0.38), tx: 0, ty: 0 },
            { name: 'TR', x0: Math.floor(w * 0.62), x1: w - 1, y0: 0, y1: Math.floor(h * 0.38), tx: w - 1, ty: 0 },
            { name: 'BR', x0: Math.floor(w * 0.62), x1: w - 1, y0: Math.floor(h * 0.62), y1: h - 1, tx: w - 1, ty: h - 1 },
            { name: 'BL', x0: 0, x1: Math.floor(w * 0.38), y0: Math.floor(h * 0.62), y1: h - 1, tx: 0, ty: h - 1 }
        ];

        var queue = new Int32Array(Math.min(imgArea, 250000));
        var corners = [];
        var diag = Math.sqrt(w * w + h * h);

        for (var zi = 0; zi < zones.length; zi++) {
            var z = zones[zi];
            var best = null;
            var bestScore = -1e9;

            for (var y = z.y0; y <= z.y1; y++) {
                var rowOff = y * w;
                for (var x = z.x0; x <= z.x1; x++) {
                    var idx = rowOff + x;
                    if (mask[idx] !== 1 || visited[idx] !== 0) continue;

                    // Iterative BFS flood-fill
                    var head = 0, tail = 0;
                    queue[tail++] = idx;
                    visited[idx] = 1;

                    var cnt = 0, sumX = 0, sumY = 0;
                    var minX = x, maxX = x, minY = y, maxY = y;

                    while (head < tail) {
                        var cur = queue[head++];
                        var cy = (cur / w) | 0;
                        var cx = cur - cy * w;
                        cnt++;
                        sumX += cx;
                        sumY += cy;
                        if (cx < minX) minX = cx;
                        if (cx > maxX) maxX = cx;
                        if (cy < minY) minY = cy;
                        if (cy > maxY) maxY = cy;

                        if (tail + 4 < queue.length) {
                            if (cx > z.x0 && mask[cur - 1] === 1 && visited[cur - 1] === 0) { visited[cur - 1] = 1; queue[tail++] = cur - 1; }
                            if (cx < z.x1 && mask[cur + 1] === 1 && visited[cur + 1] === 0) { visited[cur + 1] = 1; queue[tail++] = cur + 1; }
                            if (cy > z.y0 && mask[cur - w] === 1 && visited[cur - w] === 0) { visited[cur - w] = 1; queue[tail++] = cur - w; }
                            if (cy < z.y1 && mask[cur + w] === 1 && visited[cur + w] === 0) { visited[cur + w] = 1; queue[tail++] = cur + w; }
                        }
                    }

                    if (cnt < minArea || cnt > maxArea) continue;
                    var bw = maxX - minX + 1;
                    var bh = maxY - minY + 1;
                    var aspect = bw / bh;
                    if (aspect < 0.55 || aspect > 1.80) continue;

                    var fill = cnt / (bw * bh);
                    if (fill < 0.58) continue;

                    // Skip blobs glued directly to the very outer frame edge
                    if (minX <= 1 || minY <= 1 || maxX >= w - 2 || maxY >= h - 2) {
                        if (fill < 0.75) continue;
                    }

                    var centX = sumX / cnt;
                    var centY = sumY / cnt;
                    var distToCorner = Math.sqrt(Math.pow(centX - z.tx, 2) + Math.pow(centY - z.ty, 2)) / diag;
                    var squareness = 1.0 - Math.abs(1.0 - aspect);
                    // Prefer solid filled squares closest to the outer corner
                    var score = fill * 2.2 + squareness * 1.2 - distToCorner * 2.6;

                    if (score > bestScore) {
                        bestScore = score;
                        best = { x: centX, y: centY, area: cnt, fill: fill };
                    }
                }
            }

            if (!best) {
                return null;
            }
            corners.push(best);
        }

        // Basic quadrilateral sanity check
        var topW = Math.hypot(corners[1].x - corners[0].x, corners[1].y - corners[0].y);
        var botW = Math.hypot(corners[2].x - corners[3].x, corners[2].y - corners[3].y);
        var leftH = Math.hypot(corners[3].x - corners[0].x, corners[3].y - corners[0].y);
        var rightH = Math.hypot(corners[2].x - corners[1].x, corners[2].y - corners[1].y);

        if (topW < w * 0.25 || botW < w * 0.25 || leftH < h * 0.25 || rightH < h * 0.25) {
            return null;
        }
        return corners; // [TL, TR, BR, BL]
    }

    /**
     * Solve 8x8 linear system (Gaussian elimination with partial pivoting) for Projective Homography
     * Maps rectified destination (u, v) -> source image (sx, sy)
     */
    function computeHomography(srcPts) {
        var dstPts = [
            { x: 0, y: 0 },
            { x: RECT_W, y: 0 },
            { x: RECT_W, y: RECT_H },
            { x: 0, y: RECT_H }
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
     * Bilinear perspective warp from source ImageData into rectified 1000 x 1400 Canvas + Grayscale buffer
     */
    function warpToRectified(srcRgba, srcW, srcH, H) {
        var outCanvas = document.createElement('canvas');
        outCanvas.width = RECT_W;
        outCanvas.height = RECT_H;
        var ctx = outCanvas.getContext('2d');
        var outImg = ctx.createImageData(RECT_W, RECT_H);
        var dst = outImg.data;
        var gray = new Uint8Array(RECT_W * RECT_H);

        var h0 = H[0], h1 = H[1], h2 = H[2];
        var h3 = H[3], h4 = H[4], h5 = H[5];
        var h6 = H[6], h7 = H[7], h8 = H[8];

        var maxX = srcW - 2;
        var maxY = srcH - 2;

        for (var v = 0; v < RECT_H; v++) {
            var rowIdx = v * RECT_W;
            var numX0 = h1 * v + h2;
            var numY0 = h4 * v + h5;
            var den0  = h7 * v + h8;

            for (var u = 0; u < RECT_W; u++) {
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
        return { canvas: outCanvas, ctx: ctx, gray: gray };
    }

    /**
     * Local-contrast bubble fill metric:
     * Compares inner core disk (0..0.62*r) against local white paper ring (1.28*r..1.72*r)
     */
    function sampleBubble(gray, cx, cy, r) {
        var rIn2 = (r * 0.62) * (r * 0.62);
        var rBgMin2 = (r * 1.28) * (r * 1.28);
        var rBgMax2 = (r * 1.72) * (r * 1.72);
        var lim = Math.ceil(r * 1.75);

        var inSum = 0, inCnt = 0;
        var bgVals = [];

        var xMin = Math.max(0, Math.floor(cx - lim));
        var xMax = Math.min(RECT_W - 1, Math.ceil(cx + lim));
        var yMin = Math.max(0, Math.floor(cy - lim));
        var yMax = Math.min(RECT_H - 1, Math.ceil(cy + lim));

        for (var y = yMin; y <= yMax; y++) {
            var dy = y - cy;
            var dy2 = dy * dy;
            var rowOff = y * RECT_W;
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

        // Use 75th percentile of surrounding ring as local paper white (immune to neighboring labels)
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
        ctx.lineWidth = lineWidth || 3;
        ctx.strokeStyle = color;
        ctx.stroke();
        ctx.restore();
    }

    /**
     * Main entry point: scan HTMLImageElement / HTMLCanvasElement / HTMLVideoElement
     * options = { layoutMode: 60|100, totalQuestions: 40, threshold: 0.25, answerKeys: { 1: [1,3,2...], ... }, manualCorners: null }
     */
    function scanSheet(sourceEl, options) {
        var opts = options || {};
        var layoutMode = (opts.layoutMode === 100) ? 100 : 60;
        var totalQ = Math.max(1, Math.min(layoutMode, opts.totalQuestions || layoutMode));
        var threshold = (typeof opts.threshold === 'number') ? opts.threshold : 0.25;
        var answerKeys = opts.answerKeys || {};

        var rawW = sourceEl.videoWidth || sourceEl.naturalWidth || sourceEl.width;
        var rawH = sourceEl.videoHeight || sourceEl.naturalHeight || sourceEl.height;
        if (!rawW || !rawH) {
            return { ok: false, error: 'ไม่สามารถอ่านขนาดภาพได้' };
        }

        // Normalize working resolution (max side 1400px for crispness + speed)
        var scale = Math.min(1.0, 1400 / Math.max(rawW, rawH));
        var w = Math.max(1, Math.round(rawW * scale));
        var h = Math.max(1, Math.round(rawH * scale));

        var srcCanvas = document.createElement('canvas');
        srcCanvas.width = w;
        srcCanvas.height = h;
        var srcCtx = srcCanvas.getContext('2d', { willReadFrequently: true });
        srcCtx.drawImage(sourceEl, 0, 0, w, h);
        var imgData = srcCtx.getImageData(0, 0, w, h);
        var gray = buildGrayscale(imgData.data, w, h);

        var corners = opts.manualCorners || detectCorners(gray, w, h);
        if (!corners) {
            return {
                ok: false,
                error: 'ตรวจไม่พบจุดอ้างอิงสี่เหลี่ยมสีดำครบทั้ง 4 มุม กรุณาถ่ายภาพให้เห็นทั้งแผ่นชัดเจนบนพื้นหลังที่ตัดกับขอบกระดาษ',
                srcWidth: w,
                srcHeight: h
            };
        }

        var H = computeHomography(corners);
        if (!H) {
            return { ok: false, error: 'ไม่สามารถคำนวณการปรับมุมกระดาษได้ (Homography singular)' };
        }

        var warped = warpToRectified(imgData.data, w, h, H);
        var rGray = warped.gray;
        var rCtx = warped.ctx;

        // 1. Read 5-Digit Student ID
        var idDigits = [];
        for (var d = 0; d < 5; d++) {
            var cx = 100 + d * 58;
            var bestV = -1;
            var bestScore = 0;
            var secondScore = 0;
            for (var v = 0; v <= 9; v++) {
                var cy = 285 + v * 28;
                var sc = sampleBubble(rGray, cx, cy, 10.5);
                if (sc > bestScore) {
                    secondScore = bestScore;
                    bestScore = sc;
                    bestV = v;
                } else if (sc > secondScore) {
                    secondScore = sc;
                }
            }
            if (bestV >= 0 && bestScore >= threshold && (bestScore - secondScore) >= 0.06) {
                idDigits.push(String(bestV));
                drawCircle(rCtx, cx, 285 + bestV * 28, 12, '#0284C7', 3, 'rgba(2,132,199,0.22)');
            } else {
                idDigits.push('?');
            }
        }
        var studentId = idDigits.join('');

        // 2. Read Test Set (1..6)
        var detectedSet = 0;
        var bestSetScore = 0;
        for (var sIdx = 1; sIdx <= 6; sIdx++) {
            var scx = 470 + (sIdx - 1) * 78;
            var sFill = sampleBubble(rGray, scx, 278, 12);
            if (sFill >= threshold && sFill > bestSetScore) {
                bestSetScore = sFill;
                detectedSet = sIdx;
            }
        }
        if (detectedSet > 0) {
            drawCircle(rCtx, 470 + (detectedSet - 1) * 78, 278, 14, '#0284C7', 3, 'rgba(2,132,199,0.22)');
        }

        // 3. Read Absent / Void special markers
        var isAbsent = sampleBubble(rGray, 480, 386, 12) >= threshold;
        var isVoid   = sampleBubble(rGray, 720, 386, 12) >= threshold;
        if (isAbsent) drawCircle(rCtx, 480, 386, 14, '#D97706', 3.5, 'rgba(217,119,6,0.25)');
        if (isVoid)   drawCircle(rCtx, 720, 386, 14, '#DC2626', 3.5, 'rgba(220,38,38,0.25)');

        // Pick active answer key
        var usedSet = detectedSet;
        var setFallbackUsed = false;
        if (!answerKeys[usedSet]) {
            var availKeys = Object.keys(answerKeys);
            if (availKeys.length > 0) {
                usedSet = parseInt(availKeys[0], 10);
                setFallbackUsed = true;
            }
        }
        var activeKey = answerKeys[usedSet] || [];

        // 4. Read Questions 1..totalQ
        var blockBaseX = (layoutMode === 60) ? [120, 425, 730] : [98, 326, 554, 782];
        var chStep     = (layoutMode === 60) ? 50 : 39;
        var rowStartY  = (layoutMode === 60) ? 656 : 648;
        var rowStepY   = (layoutMode === 60) ? 35 : 28.6;
        var rowsPerCol = (layoutMode === 60) ? 20 : 25;
        var bubbleR    = (layoutMode === 60) ? 12 : 9.8;

        var answers = [];
        var correctCount = 0;
        var wrongCount = 0;
        var blankCount = 0;
        var multiCount = 0;

        for (var q = 0; q < totalQ; q++) {
            var col = Math.floor(q / rowsPerCol);
            var row = q % rowsPerCol;
            var qcy = rowStartY + row * rowStepY;
            var bx  = blockBaseX[col];

            var scores = [];
            var marked = [];
            for (var c = 0; c < 4; c++) {
                var qcx = bx + c * chStep;
                var val = sampleBubble(rGray, qcx, qcy, bubbleR);
                scores.push(val);
                if (val >= threshold) {
                    marked.push({ choice: c + 1, fill: val, x: qcx, y: qcy });
                }
            }

            // If 2 bubbles passed threshold only because one is huge and another is tiny smudge, check ratio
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
                    drawCircle(rCtx, bx + (expected - 1) * chStep, qcy, bubbleR + 2, '#D97706', 2.5, 'rgba(217,119,6,0.14)');
                }
            } else if (marked.length > 1) {
                multiCount++;
                status = 'multi';
                for (var mi = 0; mi < marked.length; mi++) {
                    drawCircle(rCtx, marked[mi].x, marked[mi].y, bubbleR + 2, '#EA580C', 3, 'rgba(234,88,12,0.22)');
                }
                if (expected >= 1 && expected <= 4) {
                    drawCircle(rCtx, bx + (expected - 1) * chStep, qcy, bubbleR * 0.45, '#2563EB', 2, '#2563EB');
                }
            } else {
                chosen = marked[0].choice;
                if (expected > 0) {
                    if (chosen === expected) {
                        correctCount++;
                        status = 'correct';
                        drawCircle(rCtx, marked[0].x, marked[0].y, bubbleR + 2.5, '#16A34A', 3.2, 'rgba(22,163,74,0.24)');
                    } else {
                        wrongCount++;
                        status = 'wrong';
                        drawCircle(rCtx, marked[0].x, marked[0].y, bubbleR + 2.5, '#DC2626', 3.2, 'rgba(220,38,38,0.24)');
                        drawCircle(rCtx, bx + (expected - 1) * chStep, qcy, bubbleR + 1.5, '#2563EB', 2.5, 'rgba(37,99,235,0.18)');
                    }
                } else {
                    status = 'marked';
                    drawCircle(rCtx, marked[0].x, marked[0].y, bubbleR + 2, '#0284C7', 2.5);
                }
            }

            answers.push({
                q: q + 1,
                chosen: chosen,
                expected: expected,
                status: status
            });
        }

        var finalScore = (isAbsent || isVoid) ? 0 : correctCount;

        return {
            ok: true,
            studentId: studentId,
            detectedSet: detectedSet,
            usedSet: usedSet,
            setFallbackUsed: setFallbackUsed,
            isAbsent: isAbsent,
            isVoid: isVoid,
            score: finalScore,
            totalQuestions: totalQ,
            correctCount: correctCount,
            wrongCount: wrongCount,
            blankCount: blankCount,
            multiCount: multiCount,
            answers: answers,
            corners: corners,
            previewDataUrl: warped.canvas.toDataURL('image/jpeg', 0.86)
        };
    }

    global.StOmrEngine = {
        scanSheet: scanSheet,
        RECT_W: RECT_W,
        RECT_H: RECT_H
    };
})(window);

