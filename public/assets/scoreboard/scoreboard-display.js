/*
 * Marquoir RBC Disonais — écran TV piloté au pavé numérique.
 *
 * L'état complet de la partie tient dans `st` :
 *   innings : séries terminées dans l'ordre chronologique (joueurs en alternance, découpées en sets par walk())
 *   run     : série en cours du joueur au billard
 *   ext     : extensions de chrono consommées [joueur 1, joueur 2] (par sets : dans le set en cours)
 *   extPrev : par sets, time-outs des sets terminés, pour les rendre si une correction rouvre un set
 *   paused  : écran « Pause » affiché (aussi chez les spectateurs)
 *   rev     : version, incrémentée à chaque modification
 * À 3 joueurs (amicale), les séries tournent 1 → 2 → 3 ; pas de sets ni de chrono.
 * 5 quilles (amicale) : chaque « série » est un coup, la main passe à chaque coup ; un coup négatif
 * est une faute dont la valeur va à l'adversaire. Pas de série en cours (run reste à 0).
 * Salade (amicale) : innings = suite des coups, n° de la figure réussie (1 à 8) ou 0 = raté, la main passe ;
 * pick = figure tirée par le marquoir pour le coup en cours (« Quick Pick »).
 * Il est gardé dans le navigateur (survit à un rechargement / une coupure Internet)
 * et poussé au serveur dès que possible ; la version la plus récente l'emporte.
 */
(function () {
    'use strict';

    const C = window.SB_CONFIG;
    const N = C.count || 2;
    const PLAYERS = N === 3 ? [1, 2, 3] : [1, 2];
    const S = C.starter;
    const O = S === 1 ? 2 : 1;
    const dist = (p) => C.distances[p];
    // Jeu par sets : nombre de sets gagnants (null en partie classique) ; dist() = points d'un set
    const SETS = C.sets;
    const SK = !!C.skittles;
    const other = (p) => (p === 1 ? 2 : 1);
    // Un coup valable rapporte au plus 16 (4 quilles latérales + rouge + carambolage), une faute 18 (+ 2 de pénalité)
    const SK_MAX = 16, SK_MAX_FOUL = 18;
    const SA = !!C.salad;
    const QP = SA && C.salad.qp;
    const FIG = SA ? C.salad.figures : [];
    const STORE_KEY = 'sb_match_' + C.id + '_' + C.startedAt;

    const $ = (id) => document.getElementById(id);
    const root = $('sbd');
    const panels = {};
    PLAYERS.forEach(function (p) { panels[p] = $('sbdPlayer' + p); });
    const zeros = () => { const o = {}; PLAYERS.forEach(function (p) { o[p] = 0; }); return o; };

    let st = loadState();
    let buffer = '';
    let syncedRev = C.server.rev;
    let lastScores = {};
    // N° du set qui vient de se terminer, tant que l'arbitre n'a pas lancé le suivant (Entrée)
    let setBreak = null;

    // ------------------------------------------------------------ état

    function loadState() {
        const srv = C.server;
        let s = {
            rev: srv.rev,
            innings: srv.innings.slice(),
            run: srv.current_run,
            ext: srv.extensions.slice(),
            finished: srv.status === 'finished',
            paused: !!srv.paused,
        };
        if (srv.picks) { s.picks = srv.picks.slice(); s.pick = srv.pick || null; }
        if (C.spectator) return s;
        try {
            const local = JSON.parse(localStorage.getItem(STORE_KEY) || 'null');
            if (local && local.rev > s.rev) s = local;
        } catch (e) { /* stockage indisponible : on garde l'état serveur */ }
        return s;
    }

    // Le joueur qui commence le 1er set garde la bille blanche ; les joueurs commencent les sets à tour de rôle
    const setStarter = (n) => (n % 2 === 1 ? S : O);
    // Joueur de la k-ième série d'un set (k depuis 0) : rotation à partir de celui qui commence
    const seriesPlayer = (first, k) => (first - 1 + k) % N + 1;

    /*
     * Découpe les séries en reprises (set, n° de reprise dans le set, joueur).
     * Un set s'arrête dès qu'un joueur atteint ses points ; le dernier set reste le set courant.
     * to / gain : joueur crédité et points crédités (5 quilles : faute → adversaire, ramené aux points restants).
     * Doit rester identique à ScoreboardMatchModel::walkInnings().
     */
    /*
     * Salade : progression de chaque joueur dans chaque figure. Le joueur 1 commence, rejoue tant qu'il réussit,
     * 0 passe la main ; une figure déjà terminée ne compte pas. Doit rester identique à ScoreboardMatchModel::walkSalad().
     */
    function saladWalk() {
        const prog = { 1: FIG.map(() => 0), 2: FIG.map(() => 0) };
        const turns = { 1: 0, 2: 0 }, high = { 1: 0, 2: 0 };
        let p = S, run = 0, closed = 0;
        st.innings.forEach(function (e) {
            if (e > 0) {
                if (FIG[e - 1] && prog[p][e - 1] < FIG[e - 1]['p' + p]) { prog[p][e - 1]++; run++; }
                return;
            }
            turns[p]++; high[p] = Math.max(high[p], run); run = 0; closed++; p = other(p);
        });
        const innings = { 1: turns[1], 2: turns[2] };
        if (run > 0) { innings[p]++; high[p] = Math.max(high[p], run); }
        return { prog: prog, cur: p, run: run, closed: closed, innings: innings, high: high };
    }
    const saladDone = (w, p) => FIG.every((f, i) => w.prog[p][i] >= f['p' + p]);

    function saladCheckEnd() {
        const w = saladWalk();
        if ((saladDone(w, 1) || saladDone(w, 2)) && (C.unequal || w.closed % 2 === 0)) st.finished = true;
    }

    // Le 1er coup de la partie se joue depuis la position de départ : seules ces figures y sont jouables
    const OPENING = ['rouge', '2 bandes', '3 bandes'];

    // Quick Pick : une figure tirée au hasard pour chaque coup, parmi celles qui restent au joueur
    function ensurePick() {
        if (!QP || st.finished) { st.pick = null; return; }
        const w = saladWalk();
        let left = FIG.map((f, i) => i + 1).filter((k) => w.prog[w.cur][k - 1] < FIG[k - 1]['p' + w.cur]);
        if (!st.innings.length) {
            const opening = left.filter((k) => OPENING.indexOf(FIG[k - 1].label.trim().toLowerCase()) !== -1);
            if (opening.length) {
                if (st.pick && opening.indexOf(st.pick) === -1) st.pick = null;
                left = opening;
            }
        }
        if (st.pick && left.indexOf(st.pick) !== -1) return;
        // Jamais deux fois de suite la même figure, même au changement de joueur, sauf s'il ne reste qu'elle
        const prev = (st.picks || []).slice(-1)[0];
        const other = left.filter((k) => k !== prev);
        if (other.length) left = other;
        st.pick = left.length ? left[Math.floor(Math.random() * left.length)] : null;
    }

    // Figures tirées coup après coup : la dernière est exclue du tirage suivant, l'annulation la retire
    function logPick() {
        if (!QP || !st.pick) return;
        (st.picks = st.picks || []).push(st.pick);
    }

    function saladHit(k) {
        if (st.finished) return;
        if (!FIG[k - 1]) { flash('Pas de figure n° ' + k); render(); return; }
        const w = saladWalk(), p = w.cur;
        if (w.prog[p][k - 1] >= FIG[k - 1]['p' + p]) { flash('Point « ' + FIG[k - 1].label + ' »\ndéjà terminé'); render(); return; }
        logPick();
        st.innings.push(k);
        flashMsg = ''; clearTimeout(flashTimer);
        // Toutes ses figures terminées : la reprise s'arrête d'elle-même
        if (saladDone(saladWalk(), p)) st.innings.push(0);
        saladCheckEnd();
        st.pick = null; ensurePick();
        commit();
    }

    function saladMiss() {
        if (st.finished) return;
        logPick();
        st.innings.push(0);
        flashMsg = ''; clearTimeout(flashTimer);
        saladCheckEnd();
        st.pick = null; ensurePick();
        commit();
    }

    function saladUndo() {
        if (!st.innings.length) return;
        st.finished = false;
        const last = st.innings.pop();
        // Fin de reprise automatique (toutes les figures terminées) : on retire aussi la figure qui l'a provoquée
        if (last === 0 && st.innings.length && st.innings[st.innings.length - 1] > 0 && saladDone(saladWalk(), saladWalk().cur)) st.innings.pop();
        st.pick = QP && st.picks && st.picks.length ? st.picks.pop() : null;
        ensurePick();
        commit();
    }

    function walk() {
        const rows = [], won = { 1: 0, 2: 0 };
        let set = 1, inSet = 0, pts = zeros(), inn = zeros(), over = false;
        st.innings.forEach(function (v) {
            if (over) return;
            const p = seriesPlayer(setStarter(set), inSet);
            let to = p, gain = v;
            if (SK) {
                to = v < 0 ? other(p) : p;
                gain = Math.min(Math.abs(v), Math.max(0, dist(to) - pts[to]));
            }
            pts[to] += gain; inn[p]++; inSet++;
            rows.push({ set: set, inning: inn[p], player: p, pts: v, to: to, gain: gain });
            if (SETS && pts[to] >= dist(to)) {
                won[to]++;
                if (won[to] >= SETS) { over = true; return; }
                set++; inSet = 0; pts = zeros(); inn = zeros();
            }
        });
        return { rows: rows, won: won, set: set, inSet: inSet };
    }

    function current() {
        if (SA) return saladWalk().cur;
        const w = walk();
        return seriesPlayer(setStarter(w.set), w.inSet);
    }

    // Toute la partie (set = null) ou un seul set
    function totals(p, set) {
        if (SA) {
            const w = saladWalk();
            return { pts: w.prog[p].reduce((a, b) => a + b, 0), inn: w.innings[p], hr: w.high[p] };
        }
        let pts = 0, inn = 0, hr = 0;
        walk().rows.forEach(function (r) {
            if (set != null && r.set !== set) return;
            if (r.to === p) pts += r.gain;
            if (r.player === p) { inn++; hr = Math.max(hr, r.pts); }
        });
        return { pts: pts, inn: inn, hr: hr };
    }

    // Score du set en cours (en partie classique : toute la partie)
    const setTotals = (p) => totals(p, walk().set);

    const remaining = () => dist(current()) - setTotals(current()).pts - st.run;

    // Reprise en cours (règles : dernière reprise, limite)
    function inningNumber() {
        const n = walk().inSet;
        return st.finished ? Math.ceil(n / N) : Math.floor(n / N) + 1;
    }

    // Reprises affichées : le compteur avance quand le joueur qui a commencé termine sa série (Entrée vers l'adversaire),
    // comme sur les marquoirs classiques — 0 avant la première série, puis 1 pendant que l'adversaire joue, etc.
    const inningsShown = () => Math.ceil(walk().inSet / N);

    const someoneReached = () => PLAYERS.some((p) => totals(p).pts >= dist(p));

    // Tour entamé alors qu'un joueur a déjà atteint ses points : les suivants terminent le tour
    function isEqualizing() {
        if (SA) {
            const w = saladWalk();
            return !st.finished && !C.unequal && w.closed % 2 === 1 && (saladDone(w, 1) || saladDone(w, 2));
        }
        return !st.finished && !C.unequal && st.innings.length % N !== 0 && someoneReached();
    }

    function commit() {
        st.rev++;
        try { localStorage.setItem(STORE_KEY, JSON.stringify(st)); } catch (e) { /* ignoré */ }
        render();
        sync();
    }

    // ------------------------------------------------------------ actions

    function addPoint() {
        if (st.finished) return;
        if (SK) { endInning(true); return; }
        if (SA) { if (QP && st.pick) saladHit(st.pick); return; }
        if (buffer) { buffer = ''; }
        if (remaining() <= 0) return;
        st.run++;
        restartClock();
        if (remaining() === 0) {
            endInning();
            return;
        }
        commit();
    }

    // foul (5 quilles) : la saisie est une faute, ses points vont à l'adversaire ; « + » seul = faute de 2
    function endInning(foul) {
        if (st.finished) return;
        if (SA) { saladMiss(); return; }
        let shot = null;
        if (SK) {
            shot = parseInt(buffer || '0', 10) || 0;
            if (foul && shot === 0) shot = 2;
            buffer = '';
            if (shot > (foul ? SK_MAX_FOUL : SK_MAX)) {
                flash(foul ? 'Une faute vaut au plus ' + SK_MAX_FOUL + ' points' : 'Un coup rapporte au plus ' + SK_MAX + ' points');
                render();
                return;
            }
            if (foul) shot = -shot;
        } else if (buffer !== '') {
            st.run = Math.min(parseInt(buffer, 10) || 0, dist(current()) - setTotals(current()).pts);
            buffer = '';
        }
        const setBefore = walk().set;
        st.innings.push(SK ? shot : st.run);
        st.run = 0;
        // L'annonce d'une faute ne doit pas rester affichée pendant les coups suivants
        if (SK && !foul) { flashMsg = ''; clearTimeout(flashTimer); }
        if (SK && foul) {
            const last = walk().rows.slice(-1)[0];
            flash('Faute de ' + C.players[last.player].last + '\n' + last.gain + ' pt' + (last.gain > 1 ? 's' : '') + ' pour ' + C.players[last.to].last);
        }
        clock.expired = false;
        checkEnd();
        const newSet = SETS && !st.finished && walk().set !== setBefore;
        if (newSet) {
            setBreak = setBefore;
            // Le nombre de time-outs choisi vaut pour chaque set : compteurs remis à zéro
            st.extPrev = (st.extPrev || []).concat([st.ext]);
            st.ext = [0, 0];
        }
        if (st.finished) {
            stopClock();
        } else if (C.clock.autoStart && !newSet) {
            restartClock();
        } else {
            resetClock();
        }
        commit();
    }

    function checkEnd() {
        if (SETS) {
            const w = walk();
            if (w.won[1] >= SETS || w.won[2] >= SETS) st.finished = true;
            return;
        }
        const n = st.innings.length;
        const reached = someoneReached();
        if (n % N !== 0) {
            // Tour pas terminé : sans égalisation, celui qui atteint ses points gagne immédiatement
            if (reached && C.unequal) st.finished = true;
        } else {
            if (reached) st.finished = true;
            if (C.inningsLimit && n / N >= C.inningsLimit) st.finished = true;
        }
    }

    function minus() {
        if (buffer) {
            buffer = buffer.slice(0, -1);
            render();
            return;
        }
        if (SA) { saladUndo(); return; }
        if (SK) {
            // 5 quilles : pas de série à rouvrir, le dernier coup est simplement retiré
            st.finished = false;
            st.innings.pop();
            commit();
            return;
        }
        if (st.finished) {
            st.finished = false;
        } else if (st.run > 0) {
            st.run--;
            commit();
            return;
        }
        if (st.innings.length) {
            const setBefore = walk().set;
            st.run = st.innings.pop();
            if (SETS && walk().set < setBefore) st.ext = (st.extPrev || []).pop() || [0, 0];
            clock.expired = false;
            stopClock();
        }
        commit();
    }

    // Écran « Pause » : reste affiché jusqu'au prochain appui sur « . » ; le chrono s'arrête
    function togglePause() {
        if (st.finished) return;
        st.paused = !st.paused;
        if (st.paused) stopClock();
        commit();
    }

    /*
     * Rejoue des séries corrigées depuis le début : null si la partie (ou un set) se serait arrêtée plus tôt,
     * ou si un joueur dépasserait ses points ; sinon indique si la partie est terminée.
     */
    function replay(arr) {
        const saved = st;
        try {
            let fin = false;
            for (let i = 0; i < arr.length; i++) {
                st = { innings: arr.slice(0, i + 1), run: 0, ext: saved.ext, finished: false };
                const w = walk();
                const r = w.rows[w.rows.length - 1];
                if (w.rows.length !== i + 1 || totals(r.player, r.set).pts > dist(r.player)) return null;
                checkEnd();
                if (st.finished && i < arr.length - 1) return null;
                fin = st.finished;
            }
            if (!fin) {
                st = { innings: arr, run: saved.run, ext: saved.ext, finished: false };
                if (setTotals(current()).pts + saved.run > dist(current())) return null;
            }
            return { finished: fin };
        } finally {
            st = saved;
        }
    }

    function digit(d) {
        if (SA) { if (!QP) saladHit(parseInt(d, 10)); return; }
        if (st.finished || buffer.length >= (SK ? 2 : 4)) return;
        buffer = (buffer === '0' ? '' : buffer) + d;
        render();
    }

    function clearBuffer() {
        buffer = '';
        render();
    }

    // ------------------------------------------------------------ chrono par coup

    // expired : temps écoulé sans time-out restant, le chrono reste bloqué jusqu'à la fin de reprise (Entrée)
    const clock = { total: C.clock.seconds * 1000, left: C.clock.seconds * 1000, running: false, endAt: 0, lastSec: null, expired: false };

    function clockLeft() {
        return clock.running ? clock.endAt - Date.now() : clock.left;
    }

    function restartClock() {
        if (!C.clock.enabled || st.finished || clock.expired) return;
        clock.total = clock.left = C.clock.seconds * 1000;
        clock.running = true;
        clock.endAt = Date.now() + clock.left;
        clock.lastSec = null;
    }

    function resetClock() {
        clock.total = clock.left = C.clock.seconds * 1000;
        clock.running = false;
        clock.lastSec = null;
    }

    function stopClock() {
        clock.left = Math.max(0, clockLeft());
        clock.running = false;
    }

    function toggleClock() {
        if (!C.clock.enabled || st.finished || clock.expired) return;
        if (clock.running) {
            stopClock();
        } else if (clock.left <= 0) {
            restartClock();
        } else {
            clock.running = true;
            clock.endAt = Date.now() + clock.left;
        }
        renderClock();
    }

    function renderClock() {
        const box = $('sbdClock');
        // Le chrono vit sur le Chromebook du billard : il n'est pas transmis aux spectateurs
        if (!C.clock.enabled || C.spectator) return;
        box.hidden = false;

        if (clock.running && clockLeft() <= 0) {
            // Chaque dépassement consomme un time-out ; celui qui épuise le compteur arrête le chrono
            const i = current() - 1;
            if (st.ext[i] < C.clock.extensions) st.ext[i]++;
            const left = C.clock.extensions - st.ext[i];
            if (left > 0) {
                clock.total = clock.left = C.clock.seconds * 1000;
                clock.endAt = Date.now() + clock.left;
                clock.lastSec = null;
                flash('Time-out utilisé\n(' + left + ' restant' + (left > 1 ? 's' : '') + ')');
                commit();
                return;
            }
            // Dernier time-out : on s'arrête sur « Temps écoulé » ; c'est l'arbitre qui passe la main (Entrée)
            clock.running = false;
            clock.left = 0;
            clock.expired = true;
            flashMsg = '';
            commit();
            return;
        }

        const left = clockLeft();
        const sec = Math.max(0, Math.ceil(left / 1000));
        const bar = $('sbdClockBar');
        $('sbdClockNum').textContent = sec;
        bar.style.width = Math.max(0, Math.min(100, left / clock.total * 100)) + '%';
        bar.classList.toggle('warn', sec <= 15 && sec > 5);
        bar.classList.toggle('danger', sec <= 5);
        box.classList.toggle('paused', !clock.running);
        box.classList.toggle('expired', left <= 0 && !st.finished);

        if (clock.running && sec !== clock.lastSec) {
            // Un seul bip, à 10 s : les bips répétés dérangeaient les joueurs
            if (sec === 10) beep(880, 0.12);
            clock.lastSec = sec;
        }
    }

    let flashMsg = '', flashTimer = null;
    function flash(msg) {
        flashMsg = msg;
        clearTimeout(flashTimer);
        flashTimer = setTimeout(function () { flashMsg = ''; render(); }, 4000);
    }

    let audio = null;
    function beep(freq, duration) {
        try {
            audio = audio || new (window.AudioContext || window.webkitAudioContext)();
            const osc = audio.createOscillator();
            const gain = audio.createGain();
            osc.frequency.value = freq;
            gain.gain.setValueAtTime(0.25, audio.currentTime);
            gain.gain.exponentialRampToValueAtTime(0.001, audio.currentTime + duration);
            osc.connect(gain).connect(audio.destination);
            osc.start();
            osc.stop(audio.currentTime + duration);
        } catch (e) { /* pas de son disponible */ }
    }

    // ------------------------------------------------------------ synchronisation serveur

    let inflight = false, retryTimer = null;

    function setSync(cls) {
        const el = $('sbdSync');
        el.className = 'sbd-sync' + (cls ? ' ' + cls : '');
        el.title = cls === 'offline' ? 'Hors ligne — les points sont gardés sur cet appareil'
                 : cls === 'pending' ? 'Envoi en cours…' : 'Synchronisé';
    }

    function sync() {
        if (C.spectator) return;
        if (st.rev <= syncedRev) { setSync(''); return; }
        if (inflight) return;
        inflight = true;
        clearTimeout(retryTimer);
        setSync('pending');
        const sent = st.rev;
        let failed = false;
        fetch(C.urls.save, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            body: JSON.stringify({ rev: st.rev, innings: st.innings, current_run: st.run, extensions: st.ext, finished: st.finished, paused: !!st.paused, picks: st.picks || [], pick: st.pick || null }),
        }).then(function (r) {
            if (r.status === 409) { window.location.href = C.urls.table; return; }
            if (!r.ok) throw new Error('HTTP ' + r.status);
            syncedRev = Math.max(syncedRev, sent);
        }).catch(function () {
            failed = true;
            setSync('offline');
            retryTimer = setTimeout(sync, 3000);
        }).finally(function () {
            inflight = false;
            // Des points ont pu être marqués pendant l'envoi
            if (!failed) sync();
        });
    }

    window.addEventListener('online', sync);

    // ------------------------------------------------------------ affichage

    /*
     * Bille jouée par un joueur. À 2 : la sienne (1 = blanche, 2 = jaune). À 3, il n'y a que deux billes :
     * elles alternent d'une série à l'autre (A blanche, B jaune, C blanche, A jaune…). Les couleurs ne
     * changent qu'au début d'un tour (Entrée après le 3e joueur), pas à chaque passage de main.
     */
    function ballOf(p) {
        if (N === 2 || !p) return p || 1;
        const n = st.innings.length;
        const round = st.finished ? Math.floor(Math.max(0, n - 1) / N) : Math.floor(n / N);
        const k = round * N + (p - S + N) % N;
        return k % 2 === 0 ? 1 : 2;
    }
    const colorOf = (p) => 'var(--sb-p' + ballOf(p) + ')';

    const fmtAvg = (pts, inn) => (inn > 0 ? pts / inn : 0).toFixed(3).replace('.', ',');
    // 5 quilles : moyenne générale = points réalisés / points de l'adversaire
    const avgText = (pts, inn, oppPts) => (!SK ? fmtAvg(pts, inn) : oppPts > 0 ? fmtAvg(pts, oppPts) : '–');
    const name = (p) => C.players[p].last + ' ' + C.players[p].first;

    // Nom de famille trop long pour la case : police réduite juste assez pour l'afficher en entier
    function fitNames() {
        document.querySelectorAll('.sbd-last').forEach(function (el) {
            el.style.fontSize = '';
            const base = parseFloat(getComputedStyle(el).fontSize);
            let size = base;
            for (let i = 0; i < 6 && el.scrollWidth > el.clientWidth + 1 && size > base * 0.4; i++) {
                size = Math.max(base * 0.4, size * el.clientWidth / el.scrollWidth * 0.98);
                el.style.fontSize = size + 'px';
            }
        });
    }
    fitNames();
    window.addEventListener('resize', fitNames);
    document.addEventListener('fullscreenchange', fitNames);
    if (document.fonts && document.fonts.ready) document.fonts.ready.then(fitNames);

    // « Pour 5 … Pour 1 » (3 bandes : à partir de 3) quand il ne manque plus que quelques points au joueur à la table
    // Pas aux 5 quilles : les points tombent par paquets
    const POUR = SK || SA ? [] : C.discipline === '3bandes' ? [3, 2, 1] : [5, 4, 3, 2, 1];
    let pourKey = null, pourTimer = null;

    function announcePour(p, left) {
        const box = $('sbdPour');
        box.style.setProperty('--pc', colorOf(p));
        box.querySelector('small').textContent = C.players[p].last;
        box.querySelector('b').textContent = 'Pour ' + left;
        box.classList.remove('show'); void box.offsetWidth; box.classList.add('show');
        clearTimeout(pourTimer);
        pourTimer = setTimeout(function () { box.classList.remove('show'); }, 2200);
    }

    function checkPour(cur) {
        const left = cur ? remaining() : null;
        const key = cur + ':' + left;
        // Pas d'annonce au chargement de la page : seulement quand la situation change
        if (pourKey !== null && key !== pourKey && POUR.indexOf(left) !== -1) announcePour(cur, left);
        pourKey = key;
    }

    // Salade : tableau des figures, une bille par point à faire (turquoise une fois réalisé)
    function renderSalad() {
        const w = saladWalk();
        const cur = st.finished ? 0 : w.cur;
        [1, 2].forEach(function (p) {
            panels[p].classList.toggle('active', p === cur);
            const score = panels[p].querySelector('[data-score]');
            const pts = totals(p).pts;
            if (lastScores[p] != null && lastScores[p] !== pts) {
                score.classList.remove('bump'); void score.offsetWidth; score.classList.add('bump');
            }
            lastScores[p] = pts;
            score.textContent = pts;
            FIG.forEach(function (f, i) {
                const box = document.querySelector('[data-dots="' + p + '-' + (i + 1) + '"]');
                const n = f['p' + p], d = w.prog[p][i];
                let html = '';
                for (let j = 0; j < n; j++) html += '<i' + (j < d ? ' class="done"' : '') + '></i>';
                box.innerHTML = html + (d >= n ? '<em class="fas fa-check"></em>' : '');
                box.classList.toggle('complete', d >= n);
            });
        });
        const pick = QP && !st.finished ? st.pick : null;
        document.querySelectorAll('[data-row]').forEach((el) => el.classList.toggle('pick', +el.dataset.row === pick));
        const banner = $('salPick');
        banner.hidden = !pick;
        if (pick) {
            banner.style.setProperty('--pc', colorOf(cur));
            banner.querySelector('b').textContent = FIG[pick - 1].label;
        }
        $('sbdInnings').textContent = Math.ceil(w.closed / 2);
        $('sbdRun').textContent = w.run;
        $('sbdNotice').textContent = flashMsg || (isEqualizing() ? "Reprise d'égalisation" : '');
        renderPause();
        renderResult();
    }

    function render() {
        if (SA) { renderSalad(); return; }
        const cur = st.finished ? 0 : current();
        checkPour(cur);

        const w = walk();
        PLAYERS.forEach(function (p) {
            // La série en cours n'est ajoutée au score qu'à la validation de la reprise (Entrée).
            // Par sets : score et moyenne portent sur le set en cours, la série max sur toute la partie.
            const t = totals(p);
            const ts = totals(p, w.set);
            const el = panels[p];
            el.classList.toggle('active', p === cur);
            if (N === 3) el.style.setProperty('--pc', colorOf(p));
            const score = el.querySelector('[data-score]');
            score.textContent = ts.pts;
            score.classList.toggle('long', ts.pts >= 100);
            if (lastScores[p] != null && lastScores[p] !== ts.pts) {
                score.classList.remove('bump'); void score.offsetWidth; score.classList.add('bump');
            }
            lastScores[p] = ts.pts;
            el.querySelector('[data-avg]').textContent = avgText(ts.pts, ts.inn, SK ? totals(other(p), w.set).pts : 0);
            el.querySelector('[data-hr]').textContent = t.hr;
            if (N === 2) renderLast5(p, el.querySelector('[data-last5]'), w);
            if (SETS) {
                let dots = '';
                for (let i = 0; i < SETS; i++) dots += '<i class="' + (i < w.won[p] ? 'fas' : 'far') + ' fa-circle"></i>';
                el.querySelector('[data-sets]').innerHTML = dots;
            }

            const ext = el.querySelector('[data-ext]');
            if (C.clock.enabled && C.clock.extensions > 0) {
                let html = '';
                for (let i = 0; i < C.clock.extensions; i++) {
                    html += '<i class="fas fa-stopwatch' + (i < st.ext[p - 1] ? ' used' : '') + '"></i>';
                }
                ext.innerHTML = html;
            }
        });

        if (SETS) {
            $('sbdSetNo').textContent = 'Set ' + w.set;
            $('sbdSetsScore').innerHTML = '<i style="color:var(--sb-p1)">' + w.won[1] + '</i> – <i style="color:var(--sb-p2)">' + w.won[2] + '</i>';
        }
        // 5 quilles : pas de case « Reprises » à l'écran
        if ($('sbdInnings')) {
            $('sbdInnings').textContent = inningsShown();
            $('sbdInningsLimit').textContent = C.inningsLimit ? 'sur ' + C.inningsLimit : '';
        }

        const runBox = $('sbdRunBox');
        runBox.style.setProperty('--run-color', colorOf(cur));
        runBox.classList.toggle('typing', buffer !== '');
        $('sbdRun').textContent = buffer !== '' ? buffer : (SK ? '–' : st.run);
        $('sbdHint').textContent = buffer === '' ? '' : SK ? 'Entrée : points · + : faute' : 'Entrée pour valider la série';

        let notice = flashMsg;
        if (clock.expired && !st.finished) notice = 'Temps écoulé\nEntrée pour passer la main';
        else if (notice) { /* message temporaire prioritaire */ }
        else if (isEqualizing()) notice = "Reprise d'égalisation";
        else if (SETS && !st.finished && w.set > 1 && w.inSet === 0 && st.run === 0) notice = C.players[setStarter(w.set)].last + ' commence le set ' + w.set;
        else if (!st.finished && C.inningsLimit && inningNumber() === C.inningsLimit) notice = 'Dernière reprise';
        $('sbdNotice').textContent = notice;

        renderSetBreak(w);
        renderPause();
        renderResult();
        renderClock();
    }

    // Chaque pause repart de l'écusson ; avec une seule image, rien ne défile
    let pauseTimer = null;
    function renderPause() {
        const on = !!st.paused && !st.finished;
        const box = $('sbdPause');
        if (on === box.classList.contains('show')) return;
        box.classList.toggle('show', on);
        clearInterval(pauseTimer);
        const slides = box.querySelectorAll('.sbd-pause-slides img');
        slides.forEach(function (img, i) { img.classList.toggle('active', i === 0); });
        if (!on || slides.length < 2) return;
        let k = 0;
        pauseTimer = setInterval(function () {
            slides[k].classList.remove('active');
            k = (k + 1) % slides.length;
            slides[k].classList.add('active');
        }, 10000);
    }

    function setSummary(w, n) {
        const rows = w.rows.filter((r) => r.set === n);
        const sum = { 1: { pts: 0, inn: 0, hr: 0 }, 2: { pts: 0, inn: 0, hr: 0 } };
        rows.forEach(function (r) {
            const t = sum[r.player];
            sum[r.to].pts += r.gain; t.inn++; t.hr = Math.max(t.hr, r.pts);
        });
        const last = rows[rows.length - 1];
        sum.winner = last && sum[last.to].pts >= dist(last.to) ? last.to : 0;
        return sum;
    }

    // Fin d'un set (hors fin de partie) : récapitulatif jusqu'à ce que l'arbitre lance le set suivant
    function renderSetBreak(w) {
        const box = $('sbdSetBreak');
        if (!box) return;
        if (setBreak !== null && (st.finished || w.set !== setBreak + 1 || w.inSet > 0 || st.run > 0)) setBreak = null;
        box.classList.toggle('open', setBreak !== null);
        if (setBreak === null) return;

        const sum = setSummary(w, setBreak);
        const next = setStarter(setBreak + 1);
        $('sbdSetBreakTitle').textContent = 'Fin du set ' + setBreak;
        $('sbdSetBreakWinner').textContent = sum.winner ? 'Set gagné par ' + name(sum.winner) : '';
        $('sbdSetBreakWinner').style.color = sum.winner === 2 ? 'var(--sb-p2)' : 'var(--sb-p1)';
        $('sbdSetBreakScore').innerHTML = $('sbdSetsScore').innerHTML;
        fillRows($('sbdSetBreakRows'), [1, 2].map((p) => [name(p), sum[p].pts, sum[p].inn, avgText(sum[p].pts, sum[p].inn, sum[other(p)].pts), sum[p].hr]));
        $('sbdSetBreakNext').textContent = C.players[next].last + ' commence le set ' + (setBreak + 1)
            + ' (bille ' + (next === 1 ? 'blanche' : 'jaune') + ')';
        $('sbdSetBreakKey').textContent = 'commencer le set ' + (setBreak + 1);
    }

    function fillRows(tbody, rows) {
        tbody.innerHTML = '';
        rows.forEach(function (cells, i) {
            const tr = document.createElement('tr');
            cells.forEach(function (v) {
                const td = document.createElement('td');
                td.textContent = v;
                tr.appendChild(td);
            });
            tr.style.color = i === 0 ? 'var(--sb-p1)' : 'var(--sb-p2)';
            tbody.appendChild(tr);
        });
    }

    // 5 dernières reprises terminées du joueur dans le set en cours, la plus récente en haut
    function renderLast5(p, box, w) {
        const mine = [];
        w.rows.forEach(function (r) { if (r.player === p && r.set === w.set) mine.push({ n: r.inning, pts: r.pts }); });
        const last = mine.slice(-5).reverse();
        let html = '';
        for (let k = 0; k < 5; k++) {
            const r = last[k];
            // 5 quilles : une faute (points donnés à l'adversaire) en rouge, précédée de « − »
            const cls = [k === 0 ? 'latest' : '', r && r.pts < 0 ? 'foul' : ''].filter(Boolean).join(' ');
            html += r
                ? '<div' + (cls ? ' class="' + cls + '"' : '') + '><small>' + r.n + '</small><b>' + (r.pts < 0 ? '−' + -r.pts : r.pts) + '</b></div>'
                : '<div class="empty"><small></small><b>–</b></div>';
        }
        box.innerHTML = html;
    }

    /*
     * Même règle que ScoreboardMatchModel::winnerOf() : distance atteinte → pourcentage de la distance
     * (handicap) ; arrêt à la limite de reprises → moyenne proportionnelle (moyenne / moyenne minimum
     * de la catégorie), ou pourcentage de la distance si une catégorie manque.
     */
    function winnerOf(t1, t2) {
        const prop = (p, t) => (C.avgMin[p] > 0 && t.inn > 0 ? (t.pts / t.inn) / C.avgMin[p] : null);
        const p1 = prop(1, t1), p2 = prop(2, t2);
        const reached = t1.pts >= dist(1) || t2.pts >= dist(2);
        if (!reached && p1 !== null && p2 !== null) {
            const r = (v) => Math.round(v * 1e9);
            return { cmp: Math.sign(r(p1) - r(p2)), proportional: true, prop: { 1: p1, 2: p2 } };
        }
        return { cmp: Math.sign(t1.pts * dist(2) - t2.pts * dist(1)), proportional: false };
    }

    /*
     * Classement à 3 joueurs { ranks: {joueur: rang} } : même règle que winnerOf(), généralisée.
     * Doit rester identique à ScoreboardMatchModel::ranking().
     */
    function ranking(t) {
        const prop = {};
        PLAYERS.forEach(function (p) { prop[p] = C.avgMin[p] > 0 && t[p].inn > 0 ? (t[p].pts / t[p].inn) / C.avgMin[p] : null; });
        const reached = PLAYERS.some((p) => t[p].pts >= dist(p));
        const useProp = !reached && PLAYERS.every((p) => prop[p] !== null);
        const r = (v) => Math.round(v * 1e9);
        const cmp = (a, b) => (useProp ? Math.sign(r(prop[a]) - r(prop[b])) : Math.sign(t[a].pts * dist(b) - t[b].pts * dist(a)));
        const ranks = {};
        PLAYERS.forEach(function (a) { ranks[a] = 1 + PLAYERS.filter((b) => b !== a && cmp(b, a) > 0).length; });
        return { ranks: ranks, proportional: useProp, prop: prop };
    }

    function renderTrioResult() {
        const t = {};
        PLAYERS.forEach(function (p) { t[p] = totals(p); });
        const res = ranking(t);
        const firsts = PLAYERS.filter((p) => res.ranks[p] === 1);
        $('sbdWinner').textContent = firsts.length === 1
            ? 'Victoire de ' + name(firsts[0])
            : 'Ex æquo : ' + firsts.map((p) => C.players[p].last).join(' et ');
        $('sbdWinner').style.color = 'var(--sb-p2)';
        $('sbdDecision').hidden = !res.proportional;
        $('sbdPropHead').hidden = !res.proportional;

        const rows = $('sbdResultRows');
        rows.innerHTML = '';
        PLAYERS.slice().sort((a, b) => res.ranks[a] - res.ranks[b] || a - b).forEach(function (p) {
            const rank = res.ranks[p];
            const cells = [(rank === 1 ? '1er' : rank + 'e') + '  ' + name(p), t[p].pts, t[p].inn, fmtAvg(t[p].pts, t[p].inn), t[p].hr];
            if (res.proportional) cells.push(res.prop[p].toFixed(3).replace('.', ','));
            const tr = document.createElement('tr');
            cells.forEach(function (v) {
                const td = document.createElement('td');
                td.textContent = v;
                tr.appendChild(td);
            });
            tr.style.color = rank === 1 ? 'var(--sb-p2)' : '#fff';
            rows.appendChild(tr);
        });
    }

    // Envoi par e-mail de la feuille de match (et de la feuille récapitulative) : le serveur envoie quand c'est dû,
    // l'écran de résultat l'interroge et montre où en est l'envoi
    let mailTimer = null, mailTries = 0;
    function watchMail() {
        const box = $('sbdMail');
        if (!box || !C.urls.mail) return;
        if (!st.finished) { box.hidden = true; clearTimeout(mailTimer); mailTimer = null; mailTries = 0; return; }
        if (mailTimer !== null) return;
        const tick = function () {
            fetch(C.urls.mail, { cache: 'no-store', headers: { 'X-Requested-With': 'XMLHttpRequest' } })
                .then(function (r) { return r.ok ? r.json() : null; })
                .then(function (d) {
                    if (!st.finished) return;
                    mailTries++;
                    if (d) renderMail(d);
                    const busy = !d || syncedRev < st.rev
                        || (d.sheet && (['sending', 'waiting'].indexOf(d.sheet.state) >= 0 || (d.sheet.state === 'none' && mailTries < 3)))
                        || (d.recap && ['sending', 'waiting', 'matches'].indexOf(d.recap.state) >= 0);
                    mailTimer = setTimeout(tick, busy ? 5000 : 30000);
                })
                .catch(function () { mailTimer = setTimeout(tick, 10000); });
        };
        mailTimer = setTimeout(tick, 1500);
    }

    function renderMail(d) {
        const box = $('sbdMail');
        box.innerHTML = '';
        const line = function (cls, icon, text, detail) {
            const div = document.createElement('div');
            div.className = 'sbd-mail-line ' + cls;
            const i = document.createElement('i');
            i.className = 'fas ' + icon + ' me-2';
            div.appendChild(i);
            div.appendChild(document.createTextNode(text));
            if (detail) {
                const sm = document.createElement('small');
                sm.textContent = detail;
                div.appendChild(sm);
            }
            box.appendChild(div);
        };
        const sh = d.sheet;
        if (sh) {
            if (sh.state === 'sent') line('ok', 'fa-envelope-circle-check', 'Feuille de match envoyée à ' + sh.at, sh.to.join(', '));
            else if (sh.state === 'error') line('ko', 'fa-triangle-exclamation', "Échec de l'envoi de la feuille de match", 'Prévenez le directeur sportif : il peut la renvoyer depuis l\'admin.');
            else if (sh.state === 'waiting') line('wait', 'fa-hourglass-half', 'Feuille de match : envoi à la signature', 'Sans signature, elle part à ' + sh.due + '.');
            else if (sh.state === 'sending') line('wait', 'fa-paper-plane', 'Envoi de la feuille de match…', 'Encore un instant pour corriger (−).');
            else if (mailTries >= 3) line('none', 'fa-envelope', 'Feuille de match : aucun destinataire coché');
        }
        const rc = d.recap;
        if (rc && rc.state !== 'none') {
            const title = 'Feuille récapitulative ' + rc.code;
            if (rc.state === 'sent') line('ok', 'fa-envelope-circle-check', title + ' envoyée à ' + rc.at, rc.detail || 'Aux deux équipes et au responsable CDR, avec les feuilles de match.');
            else if (rc.state === 'error') line('ko', 'fa-triangle-exclamation', "Échec de l'envoi de la " + title.charAt(0).toLowerCase() + title.slice(1), 'Prévenez le directeur sportif.');
            else if (rc.state === 'matches') line('wait', 'fa-hourglass-half', title + ' : en attente', rc.done + ' match' + (rc.done > 1 ? 's' : '') + ' terminé' + (rc.done > 1 ? 's' : '') + ' sur ' + rc.total + '.');
            else if (rc.state === 'waiting') line('wait', 'fa-hourglass-half', title + ' : envoi après les signatures', 'Sans signature, elle part à ' + rc.due + '.');
            else line('wait', 'fa-paper-plane', 'Envoi de la ' + title.charAt(0).toLowerCase() + title.slice(1) + '…');
        }
        box.hidden = !box.children.length;
    }

    function renderResult() {
        const box = $('sbdResult');
        box.classList.toggle('open', st.finished);
        watchMail();
        if (!st.finished) return;
        if (SETS) { renderSetsResult(); return; }
        if (N === 3) { renderTrioResult(); return; }

        const t1 = totals(1), t2 = totals(2);
        if (SA) { renderSaladResult(t1, t2); return; }
        const res = winnerOf(t1, t2);
        const cmp = res.cmp;
        $('sbdDecision').hidden = !res.proportional;
        $('sbdPropHead').hidden = !res.proportional;
        $('sbdWinner').textContent = cmp === 0 ? 'Match nul' : 'Victoire de ' + name(cmp > 0 ? 1 : 2);
        $('sbdWinner').style.color = cmp === 0 ? '#fff' : (cmp > 0 ? 'var(--sb-p1)' : 'var(--sb-p2)');

        const rows = $('sbdResultRows');
        rows.innerHTML = '';
        [[1, t1], [2, t2]].forEach(function (pair) {
            const tr = document.createElement('tr');
            const cells = [name(pair[0]), pair[1].pts, pair[1].inn, avgText(pair[1].pts, pair[1].inn, (pair[0] === 1 ? t2 : t1).pts), pair[1].hr];
            if (res.proportional) cells.push(res.prop[pair[0]].toFixed(3).replace('.', ','));
            cells.forEach(function (v) {
                const td = document.createElement('td');
                td.textContent = v;
                tr.appendChild(td);
            });
            tr.style.color = pair[0] === 1 ? 'var(--sb-p1)' : 'var(--sb-p2)';
            rows.appendChild(tr);
        });
    }

    // Salade : pas de moyenne ; points réalisés / à réaliser, pourcentage, reprises, meilleure série
    function renderSaladResult(t1, t2) {
        const cmp = winnerOf(t1, t2).cmp;
        const pct = (p, t) => { const v = Math.round(t.pts / dist(p) * 1000) / 10; return String(v).replace('.', ',') + ' %'; };
        $('sbdDecision').hidden = true;
        $('sbdWinner').textContent = cmp === 0 ? 'Match nul' : 'Victoire de ' + name(cmp > 0 ? 1 : 2);
        $('sbdWinner').style.color = cmp === 0 ? '#fff' : (cmp > 0 ? 'var(--sb-p1)' : 'var(--sb-p2)');
        $('sbdResultHead').innerHTML = '<th></th><th>Points</th><th>%</th><th>Reprises</th><th>MS</th>';
        fillRows($('sbdResultRows'), [[1, t1], [2, t2]].map((x) => [name(x[0]), x[1].pts + ' / ' + dist(x[0]), pct(x[0], x[1]), x[1].inn, x[1].hr]));
    }

    // Par sets : une colonne par set (points et reprises), sets gagnés, moyenne générale et série max
    function renderSetsResult() {
        const w = walk();
        const cmp = Math.sign(w.won[1] - w.won[2]);
        $('sbdWinner').textContent = cmp === 0 ? 'Match nul' : 'Victoire de ' + name(cmp > 0 ? 1 : 2);
        $('sbdWinner').style.color = cmp === 0 ? '#fff' : (cmp > 0 ? 'var(--sb-p1)' : 'var(--sb-p2)');
        $('sbdDecision').hidden = false;
        $('sbdDecision').textContent = Math.max(w.won[1], w.won[2]) + ' sets à ' + Math.min(w.won[1], w.won[2]);

        const sums = [];
        for (let n = 1; n <= w.set; n++) sums.push(setSummary(w, n));
        let head = '<th></th>';
        sums.forEach(function (x, i) { head += '<th>Set ' + (i + 1) + '</th>'; });
        $('sbdResultHead').innerHTML = head + '<th>Sets</th><th>Moyenne</th><th>' + (SK ? 'MC' : 'MS') + '</th>';

        fillRows($('sbdResultRows'), [1, 2].map(function (p) {
            const t = totals(p);
            const cells = [name(p)];
            sums.forEach(function (x) { cells.push(x[p].pts + ' (' + x[p].inn + ')'); });
            return cells.concat([w.won[p], avgText(t.pts, t.inn, totals(other(p)).pts), t.hr]);
        }));
    }

    // ------------------------------------------------------------ clavier / pavé numérique

    function actionFor(e) {
        const code = e.code, key = e.key;
        if (code === 'NumpadAdd' || key === '+') return 'plus';
        if (code === 'NumpadSubtract' || key === '-') return 'minus';
        if (code === 'NumpadEnter' || code === 'Enter' || key === 'Enter') return 'enter';
        if (code === 'NumpadMultiply' || key === '*') return 'clock';
        if (code === 'NumpadDivide' || key === '/') return 'clear';
        if (code === 'NumpadDecimal' || key === '.' || key === ',') return 'pause';
        // Retour arrière du pavé : le menu reste accessible sans le clavier du Chromebook
        if (key === 'Backspace' || key === 'Escape') return 'menu';
        // event.code reste « NumpadX » même avec le Verr. Num désactivé
        if (/^Numpad[0-9]$/.test(code)) return 'd' + code.slice(-1);
        if (/^[0-9]$/.test(key)) return 'd' + key;
        return null;
    }

    if (!C.spectator) {
        const menu = $('sbdMenu');
        const swapForm = $('sbdSwapForm');
        const warmupForm = $('sbdWarmupForm');
        const openMenu = () => {
            // Inverser n'a de sens qu'avant le premier coup (erreur au choix du joueur qui commence)
            swapForm.hidden = st.finished || st.innings.length > 0 || st.run > 0;
            warmupForm.hidden = swapForm.hidden || C.signed;
            // Salade : pas de correction d'une reprise ni de modification (− annule le dernier coup)
            $('sbdFixBtn').hidden = SA || st.innings.length === 0 || C.signed;
            // Feuille signée : plus aucune modification au marquoir
            menu.querySelector('[data-action="edit"]').hidden = SA || C.signed;
            $('sbdCancelForm').hidden = C.signed;
            menu.classList.add('open');
            root.classList.add('show-cursor');
            focusMenu(0);
        };
        [swapForm, warmupForm].forEach((f) => f.addEventListener('submit', function () {
            try { localStorage.removeItem(STORE_KEY); } catch (e) { /* ignoré */ }
        }));
        const closeMenu = () => { menu.classList.remove('open'); };

        // Navigation au pavé dans le menu : 8 / 2 pour se déplacer, Entrée pour valider
        let menuIndex = 0;
        const menuItems = () => [...menu.querySelectorAll('.btn')].filter((b) => b.offsetParent !== null);
        function focusMenu(i) {
            const items = menuItems();
            if (!items.length) return;
            menuIndex = (i + items.length) % items.length;
            items.forEach((b, k) => b.classList.toggle('kbd-focus', k === menuIndex));
            items[menuIndex].focus({ preventScroll: true });
        }

        // Boîte de confirmation au pavé : 4 / 6 (ou 8 / 2) changent de bouton, Retour arrière répond « non »
        function swalKey(e, a) {
            if (a === 'menu') { e.preventDefault(); e.stopPropagation(); Swal.clickCancel(); return; }
            if (['d2', 'd4', 'd6', 'd8'].indexOf(a) === -1) return;
            // La boîte gère déjà les flèches (Verr. Num désactivé) : on évite un double changement
            e.preventDefault();
            e.stopPropagation();
            const ok = Swal.getConfirmButton(), no = Swal.getCancelButton();
            (document.activeElement === ok ? no : ok).focus();
        }

        // ---------------------------------------------- correction d'une reprise quelconque

        // idx : série sélectionnée (index dans st.innings) ; edit : saisie en cours (null = navigation)
        const fix = { open: false, idx: 0, edit: null, msg: '', err: false };

        // Lignes du tableau : une par reprise (et par set), avec l'index de la série de chaque joueur
        function fixRows() {
            const rows = [], byKey = {};
            walk().rows.forEach(function (r, i) {
                const key = r.set + ':' + r.inning;
                if (!byKey[key]) { byKey[key] = { set: r.set, inning: r.inning, cells: {} }; rows.push(byKey[key]); }
                byKey[key].cells[r.player] = i;
            });
            return rows;
        }

        function openFix() {
            if (!st.innings.length) return;
            Object.assign(fix, { open: true, idx: st.innings.length - 1, edit: null, msg: '', err: false });
            renderFix();
        }

        function closeFix() {
            fix.open = false;
            $('sbdFix').classList.remove('open');
        }

        function moveFix(dRow, dCol) {
            const rows = fixRows();
            let r = rows.findIndex((x) => PLAYERS.some((q) => x.cells[q] === fix.idx));
            const p = PLAYERS.find((q) => rows[r].cells[q] === fix.idx);
            if (dCol) {
                const present = PLAYERS.filter((q) => rows[r].cells[q] !== undefined);
                const j = present.indexOf(p);
                fix.idx = rows[r].cells[present[(j + dCol + present.length) % present.length]];
            } else {
                r = Math.max(0, Math.min(rows.length - 1, r + dRow));
                fix.idx = rows[r].cells[p] !== undefined ? rows[r].cells[p] : rows[r].cells[PLAYERS.find((q) => rows[r].cells[q] !== undefined)];
            }
            fix.msg = '';
        }

        function applyFix() {
            const arr = st.innings.slice();
            let v = parseInt(fix.edit || '0', 10) || 0;
            if (SK && fix.edit.charAt(0) === '-') {
                v = -(Math.abs(v) || 2);
                if (-v > SK_MAX_FOUL) { fix.msg = 'Une faute vaut au plus ' + SK_MAX_FOUL + ' points.'; fix.err = true; return; }
            } else if (SK && v > SK_MAX) {
                fix.msg = 'Un coup rapporte au plus ' + SK_MAX + ' points.'; fix.err = true; return;
            }
            arr[fix.idx] = v;
            const res = replay(arr);
            if (!res) {
                fix.msg = 'Impossible : avec cette série, un joueur dépasserait ses points ou la partie se serait arrêtée plus tôt.';
                fix.err = true;
                return;
            }
            st.innings = arr;
            st.finished = res.finished;
            if (st.finished) { st.run = 0; stopClock(); }
            setBreak = null;
            fix.edit = null;
            fix.msg = 'Reprise corrigée.';
            fix.err = false;
            commit();
        }

        function fixKey(a) {
            if (fix.edit !== null) {
                if (a === 'enter') applyFix();
                else if (a === 'menu') fix.edit = null;
                else if (a === 'clear') fix.edit = '';
                // 5 quilles : « + » fait de la saisie une faute (ou l'annule)
                else if (a === 'plus' && SK) fix.edit = fix.edit.charAt(0) === '-' ? fix.edit.slice(1) : '-' + fix.edit;
                else if (a.charAt(0) === 'd' && fix.edit.replace('-', '').length < (SK ? 2 : 3)) {
                    const neg = fix.edit.charAt(0) === '-', digits = fix.edit.replace('-', '');
                    fix.edit = (neg ? '-' : '') + (digits === '0' ? '' : digits) + a.slice(1);
                }
            } else if (a === 'menu') {
                closeFix();
                return;
            } else if (a === 'enter') {
                fix.edit = '';
                fix.msg = '';
            } else if (a === 'd8') moveFix(-1, 0);
            else if (a === 'd2') moveFix(1, 0);
            else if (a === 'd4') moveFix(0, -1);
            else if (a === 'd6') moveFix(0, 1);
            renderFix();
        }

        function renderFix() {
            if (!fix.open) return;
            $('sbdFix').classList.add('open');
            const tbody = $('sbdFixRows');
            let html = '', lastSet = 0;
            fixRows().forEach(function (row) {
                if (SETS && row.set !== lastSet) {
                    html += '<tr class="sbd-fix-set"><td colspan="' + (N + 1) + '">Set ' + row.set + '</td></tr>';
                    lastSet = row.set;
                }
                html += '<tr><td>' + row.inning + '</td>';
                PLAYERS.forEach(function (p) {
                    const i = row.cells[p];
                    if (i === undefined) { html += '<td class="empty">–</td>'; return; }
                    const sel = i === fix.idx;
                    let val = sel && fix.edit !== null ? (fix.edit.replace('-', '') === '' ? fix.edit + '_' : fix.edit) : String(st.innings[i]);
                    const foul = val.charAt(0) === '-';
                    if (foul) val = '−' + val.slice(1) + ' F';
                    html += '<td class="' + (sel ? 'sel' + (fix.edit !== null ? ' editing' : '') : '') + (foul ? ' foul' : '') + '">' + val + '</td>';
                });
                html += '</tr>';
            });
            tbody.innerHTML = html;
            const sel = tbody.querySelector('.sel');
            if (sel) sel.scrollIntoView({ block: 'nearest' });
            const msg = $('sbdFixMsg');
            msg.textContent = fix.msg;
            msg.classList.toggle('err', fix.err);
            $('sbdFixHelp').innerHTML = fix.edit !== null
                ? (SK ? '<kbd>0-9</kbd> points du coup &nbsp;·&nbsp; <kbd>+</kbd> faute oui / non' : '<kbd>0-9</kbd> nouvelle série') + ' &nbsp;·&nbsp; <kbd>Entrée</kbd> valider &nbsp;·&nbsp; <kbd>/</kbd> effacer &nbsp;·&nbsp; <kbd>⌫</kbd> annuler'
                : '<kbd>8</kbd> <kbd>2</kbd> reprise &nbsp;·&nbsp; <kbd>4</kbd> <kbd>6</kbd> joueur &nbsp;·&nbsp; <kbd>Entrée</kbd> corriger &nbsp;·&nbsp; <kbd>⌫</kbd> fermer';
        }

        // Phase de capture sur window : la boîte de confirmation intercepte sinon les touches avant nous
        window.addEventListener('keydown', function (e) {
            const a = actionFor(e);
            // Entrée et Échap sont gérés par la boîte de confirmation elle-même
            if (window.Swal && Swal.isVisible()) { swalKey(e, a); return; }
            if (!a) return;
            e.preventDefault();

            if (fix.open) {
                if (!e.repeat) fixKey(a);
                return;
            }
            if (menu.classList.contains('open')) {
                if (e.repeat) return;
                if (a === 'menu') closeMenu();
                else if (a === 'd8') focusMenu(menuIndex - 1);
                else if (a === 'd2') focusMenu(menuIndex + 1);
                else if (a === 'enter') { const b = menuItems()[menuIndex]; if (b) b.click(); }
                return;
            }
            // 5 quilles : une touche maintenue ne doit pas enchaîner fautes ou annulations
            if (e.repeat && (SK || SA || (a !== 'plus' && a !== 'minus'))) return;
            enterFullscreen();

            if (a === 'pause') { togglePause(); return; }
            if (st.paused) return;

            if (setBreak !== null) {
                if (a === 'enter') {
                    setBreak = null;
                    if (C.clock.autoStart) restartClock();
                    render();
                }
                else if (a === 'minus') { setBreak = null; minus(); }
                else if (a === 'menu') openMenu();
                return;
            }

            if (st.finished) {
                if (a === 'enter') window.location.href = C.urls.table;
                else if (a === 'minus' && !C.signed) minus();
                else if (a === 'plus' && !e.repeat && C.urls.rematch) confirmRematch();
                else if (a === 'plus' && !e.repeat && C.urls.sign) goSign();
                else if (a === 'menu') openMenu();
                return;
            }

            switch (a) {
                case 'plus':  addPoint(); break;
                case 'minus': minus(); break;
                case 'enter': endInning(false); break;
                case 'clock': toggleClock(); break;
                case 'clear': clearBuffer(); break;
                case 'menu':  openMenu(); break;
                default:      digit(a.slice(1));
            }
        }, true);

        menu.addEventListener('click', function (e) {
            const btn = e.target.closest('[data-action]');
            if (e.target === menu || (btn && btn.dataset.action === 'close')) closeMenu();
            if (btn && btn.dataset.action === 'fullscreen') { enterFullscreen(); closeMenu(); }
            if (btn && btn.dataset.action === 'print') { closeMenu(); printSheet(); }
            if (btn && btn.dataset.action === 'cancel') confirmCancel();
            if (btn && btn.dataset.action === 'fix') { closeMenu(); openFix(); }
            if (btn && btn.dataset.action === 'edit') {
                // Les dernières reprises doivent être enregistrées avant de quitter l'écran
                btn.disabled = true;
                waitSynced(8000).then(function () { window.location.href = C.urls.edit; }, function () {
                    btn.disabled = false;
                    closeMenu();
                    flash('Pas de connexion :\nréessayez dans un instant');
                    render();
                });
            }
        });

        // Le résultat doit être enregistré sur le serveur avant de quitter la page
        function waitSynced(timeoutMs) {
            sync();
            const until = Date.now() + timeoutMs;
            return new Promise(function (resolve, reject) {
                (function check() {
                    if (st.rev <= syncedRev) return resolve();
                    if (Date.now() > until) return reject();
                    setTimeout(check, 200);
                })();
            });
        }

        // Le résultat doit être sur le serveur avant d'être signé
        let signing = false;
        function goSign() {
            if (signing) return;
            signing = true;
            const btn = $('sbdSignBtn');
            if (btn) btn.disabled = true;
            waitSynced(8000).then(function () { window.location.href = C.urls.sign; }, function () {
                signing = false;
                if (btn) btn.disabled = false;
                flash('Pas de connexion :\nréessayez dans un instant');
                render();
            });
        }
        if ($('sbdSignBtn')) $('sbdSignBtn').addEventListener('click', goSign);

        // PDF chargé dans un cadre invisible puis boîte d'impression de Chrome : pas d'onglet à refermer au marquoir
        let printing = false;
        function printSheet() {
            if (printing) return;
            printing = true;
            flash('Préparation de la feuille de match…');
            const old = $('sbdPrintFrame');
            if (old) old.remove();
            const frame = document.createElement('iframe');
            frame.id = 'sbdPrintFrame';
            frame.style.cssText = 'position:fixed;right:0;bottom:0;width:1px;height:1px;border:0;opacity:0';
            frame.onload = function () {
                setTimeout(function () {
                    printing = false;
                    try { frame.contentWindow.focus(); frame.contentWindow.print(); }
                    catch (err) { window.open(C.urls.print, '_blank'); }
                }, 500);
            };
            frame.src = C.urls.print;
            document.body.appendChild(frame);
        }

        function confirmRematch() {
            const form = $('sbdRematchForm');
            if (!form) return;
            if (!window.Swal) { waitSynced(5000).then(function () { form.submit(); }, function () {}); return; }
            Swal.fire({
                title: 'Rejouer la même partie ?',
                html: 'Mêmes joueurs, même mode de jeu.<br><kbd>Entrée</kbd> oui &nbsp;·&nbsp; <kbd>⌫</kbd> non',
                icon: 'question',
                showCancelButton: true,
                confirmButtonText: 'Oui, rejouer',
                cancelButtonText: 'Non',
                reverseButtons: true,
                focusConfirm: true,
                showLoaderOnConfirm: true,
                allowOutsideClick: () => !Swal.isLoading(),
                preConfirm: function () {
                    return waitSynced(8000).catch(function () {
                        Swal.showValidationMessage("Résultat pas encore enregistré (connexion ?). Réessayez dans un instant.");
                        return false;
                    });
                },
                background: '#16213d',
                color: '#eef1f7',
                iconColor: '#38bdf8',
                confirmButtonColor: '#84252B',
                cancelButtonColor: '#475569',
                customClass: { popup: 'sbd-swal' },
            }).then(function (r) {
                if (!r.isConfirmed) return;
                try { localStorage.removeItem(STORE_KEY); } catch (e) { /* ignoré */ }
                form.submit();
            });
        }

        function confirmCancel() {
            const form = $('sbdCancelForm');
            if (!window.Swal) { form.submit(); return; }
            Swal.fire({
                title: form.dataset.title,
                text: form.dataset.text,
                icon: 'warning',
                showCancelButton: true,
                confirmButtonText: form.dataset.confirm,
                cancelButtonText: 'Non, continuer la partie',
                reverseButtons: true,
                focusCancel: true,
                footer: '<span class="sbd-swal-keys"><kbd>4</kbd> <kbd>6</kbd> choisir &nbsp;·&nbsp; <kbd>Entrée</kbd> valider &nbsp;·&nbsp; <kbd>⌫</kbd> non</span>',
                background: '#16213d',
                color: '#eef1f7',
                iconColor: '#f59e0b',
                confirmButtonColor: '#84252B',
                cancelButtonColor: '#475569',
                customClass: { popup: 'sbd-swal' },
            }).then(function (r) { if (r.isConfirmed) form.submit(); });
        }

        root.addEventListener('dblclick', openMenu);

        let cursorTimer = null;
        document.addEventListener('mousemove', function () {
            root.classList.add('show-cursor');
            clearTimeout(cursorTimer);
            cursorTimer = setTimeout(function () { if (!menu.classList.contains('open')) root.classList.remove('show-cursor'); }, 3000);
        });
    }

    function enterFullscreen() {
        if (!document.fullscreenElement && document.documentElement.requestFullscreen) {
            document.documentElement.requestFullscreen().catch(function () { /* refusé : on reste en fenêtre */ });
        }
    }

    // Empêche le Chromebook de se mettre en veille pendant la partie
    let wakeLock = null;
    async function keepAwake() {
        try {
            if ('wakeLock' in navigator && document.visibilityState === 'visible') {
                wakeLock = await navigator.wakeLock.request('screen');
            }
        } catch (e) { wakeLock = null; }
    }
    document.addEventListener('visibilitychange', keepAwake);
    keepAwake();

    function tickTime() {
        const d = new Date();
        $('sbdTime').textContent = String(d.getHours()).padStart(2, '0') + ':' + String(d.getMinutes()).padStart(2, '0');
    }
    setInterval(tickTime, 10000);
    tickTime();

    setInterval(function () { if (C.clock.enabled) renderClock(); }, 200);

    // Spectateur : on relit l'état du serveur toutes les 2 secondes
    function poll() {
        fetch(C.urls.state, { cache: 'no-store' })
            .then(function (r) { return r.ok ? r.json() : null; })
            .then(function (d) {
                $('sbdLive').classList.toggle('offline', !d);
                if (!d) return;
                if (d.status === 'scheduled' || d.status === 'cancelled') { window.location.reload(); return; }
                if (d.rev !== st.rev || (d.status === 'finished') !== st.finished || !!d.paused !== !!st.paused) {
                    st = { rev: d.rev, innings: d.innings.slice(), run: d.current_run, ext: d.extensions.slice(), finished: d.status === 'finished', paused: !!d.paused };
                    render();
                }
            })
            .catch(function () { $('sbdLive').classList.add('offline'); });
    }

    if (SA && !C.spectator && !st.finished && !st.pick) ensurePick();
    render();
    if (C.spectator) {
        setInterval(poll, 2000);
    } else {
        sync();
    }
})();
