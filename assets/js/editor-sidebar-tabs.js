/**
 * Gutenberg Block Editor Sidebar — Pure Tab & Brand UI Components.
 *
 * Consumes `window.ShowInAIStudioRules` as the single source of truth for asset options,
 * channel draft safety, media requirements, and credit lock evaluation.
 */
(function (wp, rules) {
  "use strict";

  const { createElement: el, Fragment } = wp.element;
  const { Button, CheckboxControl, Notice, PanelBody, SelectControl, Spinner, ToggleControl } = wp.components;

  const ALLOWED_SEVS = new Set(["critical", "high", "medium", "low"]);

  function safeHttpUrl(raw, fallback) {
    try {
      const u = new URL(String(raw || "").trim());
      if (u.protocol === "https:" || u.protocol === "http:") return u.href;
    } catch {}
    return fallback || "";
  }

  function BrandMiniIcon() {
    return el(
      "svg",
      { className: "sai-sb-brand-mini", xmlns: "http://www.w3.org/2000/svg", viewBox: "0 0 100 100", fill: "none", "aria-hidden": "true" },
      el("path", { d: "M 34.51 1.00 L 65.49 1.00 C 75.14 1.00 79.96 1.00 85.16 2.64 C 90.83 4.71 95.29 9.17 97.36 14.84 C 99.00 20.04 99.00 24.86 99.00 34.51 L 99.00 65.49 C 99.00 75.14 99.00 79.96 97.36 85.16 C 95.29 90.83 90.83 95.29 85.16 97.36 C 79.96 99.00 75.14 99.00 65.49 99.00 L 34.51 99.00 C 24.86 99.00 20.04 99.00 14.84 97.36 C 9.17 95.29 4.71 90.83 2.64 85.16 C 1.00 79.96 1.00 75.14 1.00 65.49 L 1.00 34.51 C 1.00 24.86 1.00 20.04 2.64 14.84 C 4.71 9.17 9.17 4.71 14.84 2.64 C 20.04 1.00 24.86 1.00 34.51 1.00 Z", fill: "#0A0C10" }),
      el("path", { fillRule: "evenodd", d: "M 80.0 50.5 A 30.5 30.5 0 1 0 19.0 50.5 A 30.5 30.5 0 1 0 80.0 50.5 Z M 72.5 45.7 A 18.2 18.2 0 1 1 36.1 45.7 A 18.2 18.2 0 1 1 72.5 45.7 Z", fill: "#FFFFFF" }),
    );
  }

  function ToolbarGlyphIcon() {
    return el(
      "svg",
      { width: 20, height: 20, viewBox: "0 0 100 100", xmlns: "http://www.w3.org/2000/svg" },
      el("path", { fillRule: "evenodd", d: "M 80.0 50.5 A 30.5 30.5 0 1 0 19.0 50.5 A 30.5 30.5 0 1 0 80.0 50.5 Z M 72.5 45.7 A 18.2 18.2 0 1 1 36.1 45.7 A 18.2 18.2 0 1 1 72.5 45.7 Z", fill: "currentColor" }),
    );
  }

  function Tip(props) {
    return el(
      "details",
      { className: "sai-sb-tip" },
      el("summary", { "aria-label": "Help" }, "?"),
      el("div", { className: "sai-sb-tip-box" }, props.text),
    );
  }

  function renderScoreTab({ summary, auditState, runAudit }) {
    const vis = summary?.visibility || {};
    const rdy = summary?.readiness || {};
    const score = typeof rdy.score === "number" ? Math.max(0, Math.min(100, Math.round(rdy.score))) : null;
    const fmtPct = (v) => (typeof v === "number" ? `${v}%` : "--");
    const topIssues = Array.isArray(summary?.top_issues) ? summary.top_issues.slice(0, 3) : [];

    return el(
      PanelBody,
      { initialOpen: true },
      el(
        "div",
        { className: "sai-sb-head-row" },
        el("span", { className: "sai-sb-label" }, "AI Search Readiness"),
        el(Tip, { text: "Checks how well AI engines can crawl and cite your site. Running a check uses 0 credits." }),
      ),
      el(
        "div",
        { className: "sai-sb-score-card" },
        el(
          "div",
          { className: "sai-sb-score-top" },
          el("div", { className: "sai-sb-score-num" }, score !== null ? String(score) : "--", el("span", null, " / 100")),
          el(
            "span",
            { className: "sai-sb-muted", style: { margin: 0 } },
            typeof rdy.open_blockers_count === "number"
              ? `${rdy.open_blockers_count} ${rdy.open_blockers_count === 1 ? "blocker" : "blockers"}`
              : "",
          ),
        ),
        el(
          "div",
          { className: "sai-sb-bar-track" },
          el("div", { className: "sai-sb-bar-fill", style: { width: `${score !== null ? score : 0}%` } }),
        ),
        el(
          "div",
          { className: "sai-sb-mini-row" },
          el("div", { className: "sai-sb-mini" }, el("span", null, "Mentions"), el("strong", null, fmtPct(vis.mention_rate_pct))),
          el("div", { className: "sai-sb-mini" }, el("span", null, "Citations"), el("strong", null, fmtPct(vis.citation_rate_pct))),
        ),
      ),
      topIssues.length > 0 &&
        el(
          "ul",
          { className: "sai-sb-issues" },
          topIssues.map((iss, idx) => {
            const rawSev = String(iss.severity || "medium").toLowerCase();
            const sev = ALLOWED_SEVS.has(rawSev) ? rawSev : "medium";
            return el(
              "li",
              { key: idx },
              el(
                "details",
                { className: "sai-sb-issue-item" },
                el(
                  "summary",
                  null,
                  el("span", { className: `sai-sb-dot-sev sai-sb-dot-${sev}` }),
                  el("span", null, iss.title),
                ),
                iss.fix && el("div", { className: "sai-sb-issue-fix" }, iss.fix),
              ),
            );
          }),
        ),
      el(
        Button,
        { variant: "primary", className: "sai-sb-full-btn", onClick: runAudit, disabled: auditState.loading },
        auditState.loading ? el(Spinner) : "Run AI Check",
      ),
      auditState.error && el(Notice, { status: "error", isDismissible: false }, auditState.error),
      auditState.data &&
        el(
          "div",
          { className: "showinai-result-card" },
          el(
            "strong",
            null,
            ["completed", "succeeded"].includes(String(auditState.data.status || "").toLowerCase())
              ? "AI check completed"
              : "AI check started",
          ),
          el(
            "p",
            null,
            [
              auditState.data.readiness_score != null ? `Score: ${auditState.data.readiness_score}/100` : null,
              auditState.data.scanned_pages != null ? `${auditState.data.scanned_pages} page(s)` : null,
              auditState.data.total_findings_count != null ? `${auditState.data.total_findings_count} issue(s)` : null,
              `Status: ${auditState.data.status || "running"}`,
            ]
              .filter(Boolean)
              .join(" · "),
          ),
        ),
    );
  }

  function renderShareTab({
    cfg,
    channels,
    channelsSetupUrl,
    channelsNeedsStudio,
    selectedChannels,
    setSelectedChannels,
    asDraft,
    setAsDraft,
    pubState,
    runPublish,
  }) {
    const pickedNames = Object.keys(selectedChannels).filter((k) => selectedChannels[k]);
    const draftPolicy = rules.evaluateDraftPolicy(channels, pickedNames, asDraft);
    const pubSummary = pubState.data ? rules.summarizePublishResults(pubState.data.results) : null;

    return el(
      PanelBody,
      { initialOpen: true },
      el(
        "div",
        { className: "sai-sb-head-row" },
        el("span", { className: "sai-sb-label" }, "Share This Post"),
        el(Tip, { text: "Publish or save drafts of this post across your connected social and publishing channels." }),
      ),
      channels.length > 0
        ? el(
            Fragment,
            null,
            channels.map((ch) => {
              const needsMedia = rules.isMediaRequiredChannel(ch.channel);
              const label = rules.formatChannelLabel(ch, { includePlatformPrefix: true });
              return el(CheckboxControl, {
                key: ch.connection_id || ch.channel,
                label,
                disabled: needsMedia,
                checked: !needsMedia && Boolean(selectedChannels[ch.channel]),
                onChange: (checked) => !needsMedia && setSelectedChannels((prev) => ({ ...prev, [ch.channel]: checked })),
              });
            }),
            el(ToggleControl, {
              label: "Save as draft first",
              checked: draftPolicy.effectiveDraft,
              disabled: !draftPolicy.canDraft,
              help: draftPolicy.hintText || undefined,
              onChange: (val) => {
                if (draftPolicy.canDraft) setAsDraft(val);
              },
            }),
            el(
              Button,
              { variant: "primary", className: "sai-sb-full-btn", onClick: runPublish, disabled: pubState.loading },
              pubState.loading ? el(Spinner) : "Share Post",
            ),
          )
        : el(
            "div",
            { className: "sai-sb-channel-box" },
            el("strong", null, channelsNeedsStudio ? "Publish via ShowInAI Studio" : "Connect your social channels"),
            el(
              "div",
              { className: "sai-sb-platforms" },
              rules.POPULAR_PLATFORMS.map((p) => el("span", { key: p, className: "sai-sb-plat-pill" }, p)),
            ),
            el(
              Button,
              {
                variant: "primary",
                className: "sai-sb-full-btn",
                href: safeHttpUrl(channelsSetupUrl, safeHttpUrl(cfg.dashboardUrl, rules.DEFAULT_DASHBOARD_URL)),
                target: "_blank",
                rel: "noopener noreferrer",
              },
              channelsNeedsStudio ? "Open Publishing Studio →" : "Connect Channels →",
            ),
            el(
              "div",
              { className: "sai-sb-oss-foot" },
              "Prefer free local publishing? ",
              el(
                "a",
                { href: "https://postzebra.com/", target: "_blank", rel: "noopener noreferrer" },
                "PostZebra CLI (MIT) →",
              ),
            ),
          ),
      pubState.error &&
        el(
          Notice,
          { status: "error", isDismissible: false },
          pubState.error,
          safeHttpUrl(pubState.actionUrl, "") &&
            el("div", { style: { marginTop: 6 } }, el("a", { href: safeHttpUrl(pubState.actionUrl, ""), target: "_blank", rel: "noopener noreferrer" }, "Upgrade Plan →")),
        ),
      pubSummary &&
        (pubSummary.allFailed
          ? el(Notice, { status: "error", isDismissible: false }, pubSummary.summary)
          : el(
              "div",
              { className: "showinai-result-card" },
              el("strong", null, `Shared to ${pubSummary.okCount}/${pubSummary.total} channel(s)`),
              (pubState.data.results || []).map((r) =>
                el("p", { key: r.channel }, `${r.channel}: ${r.ok ? r.status : r.error || "failed"}`),
              ),
            )),
    );
  }

  function renderCreateTab({ cfg, assetType, setAssetType, estimate, genState, runGenerate }) {
    const lock = rules.evaluateCreditLock(estimate, cfg.billingUrl || cfg.dashboardUrl);

    return el(
      PanelBody,
      { initialOpen: true },
      el(
        "div",
        { className: "sai-sb-head-row" },
        el("span", { className: "sai-sb-label" }, "Repurpose This Post"),
        el(Tip, { text: "Turn this post into a short AI video, podcast audio, or social pack directly from your draft." }),
      ),
      el(SelectControl, {
        label: "Format",
        value: assetType,
        options: rules.ASSET_CATALOG.map((o) => ({ label: o.label, value: o.value })),
        onChange: setAssetType,
      }),
      lock.cost !== null &&
        el(
          "div",
          { className: "showinai-credit-meta" },
          el("span", null, `${lock.cost} credits`),
          lock.remaining !== null && el("span", null, `${Number(lock.remaining).toLocaleString()} ${lock.remainingSuffix}`),
        ),
      lock.locked
        ? el(
            "div",
            { className: "sai-sb-lock-card" },
            el("strong", null, lock.title),
            el("p", null, lock.message),
            el(
              Button,
              {
                variant: "primary",
                className: "sai-sb-full-btn",
                href: safeHttpUrl(lock.billingUrl, rules.DEFAULT_BILLING_URL),
                target: "_blank",
                rel: "noopener noreferrer",
              },
              "Upgrade to Unlock →",
            ),
          )
        : el(
            Button,
            { variant: "primary", className: "sai-sb-full-btn", onClick: runGenerate, disabled: genState.loading },
            genState.loading ? el(Spinner) : "Create from This Post",
          ),
      genState.error &&
        el(
          Notice,
          { status: "error", isDismissible: false },
          genState.error,
          safeHttpUrl(genState.actionUrl, "") &&
            el("div", { style: { marginTop: 6 } }, el("a", { href: safeHttpUrl(genState.actionUrl, ""), target: "_blank", rel: "noopener noreferrer" }, "Upgrade Plan →")),
        ),
      genState.data &&
        el(
          "div",
          { className: "showinai-result-card" },
          el(
            "strong",
            null,
            ["ready", "completed", "succeeded"].includes(String(genState.data.status || "").toLowerCase())
              ? "Draft ready"
              : "Creation started",
          ),
          el("p", null, `Status: ${genState.data.status || "producing"}`),
          el(
            "p",
            null,
            el(
              "a",
              {
                href: safeHttpUrl(genState.data.review_url, safeHttpUrl(cfg.dashboardUrl, rules.DEFAULT_DASHBOARD_URL)),
                target: "_blank",
                rel: "noopener noreferrer",
              },
              "View in Studio →",
            ),
          ),
        ),
    );
  }

  window.ShowInAIEditorTabs = Object.freeze({
    BrandMiniIcon,
    ToolbarGlyphIcon,
    renderScoreTab,
    renderShareTab,
    renderCreateTab,
  });
})(window.wp, window.ShowInAIStudioRules);
