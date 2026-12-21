(function (wp) {
  const { registerPlugin } = wp.plugins;
  const editorPkg = wp.editor && wp.editor.PluginSidebar ? wp.editor : wp.editPost;
  const { PluginSidebar, PluginSidebarMoreMenuItem } = editorPkg;
  const { createElement: el, Fragment, useEffect, useState } = wp.element;
  const { Button, CheckboxControl, Notice, PanelBody, SelectControl, Spinner, TabPanel, ToggleControl } = wp.components;
  const { useSelect } = wp.data;
  const apiFetch = wp.apiFetch;
  const cfg = window.showinaiEditor || {};

  const ASSET_OPTIONS = [
    { label: "Short Video (10s)", value: "video_ai_gen_lite", duration: 10 },
    { label: "Explainer Video (60s)", value: "video_standard", duration: 60 },
    { label: "Podcast Audio (3m)", value: "podcast_standard", duration: 180 },
    { label: "Social Post Pack", value: "social_post", duration: 0 },
    { label: "Deep GEO Article", value: "article_deep", duration: 0 },
  ];

  const POPULAR_PLATFORMS = ["LinkedIn", "Medium", "Dev.to", "X", "Reddit", "Facebook", "Bluesky", "Telegram"];

  function BrandMiniIcon() {
    return el(
      "svg",
      { className: "sai-sb-brand-mini", xmlns: "http://www.w3.org/2000/svg", viewBox: "0 0 100 100", fill: "none", "aria-hidden": "true" },
      el("path", { d: "M 34.51 1.00 L 65.49 1.00 C 75.14 1.00 79.96 1.00 85.16 2.64 C 90.83 4.71 95.29 9.17 97.36 14.84 C 99.00 20.04 99.00 24.86 99.00 34.51 L 99.00 65.49 C 99.00 75.14 99.00 79.96 97.36 85.16 C 95.29 90.83 90.83 95.29 85.16 97.36 C 79.96 99.00 75.14 99.00 65.49 99.00 L 34.51 99.00 C 24.86 99.00 20.04 99.00 14.84 97.36 C 9.17 95.29 4.71 90.83 2.64 85.16 C 1.00 79.96 1.00 75.14 1.00 65.49 L 1.00 34.51 C 1.00 24.86 1.00 20.04 2.64 14.84 C 4.71 9.17 9.17 4.71 14.84 2.64 C 20.04 1.00 24.86 1.00 34.51 1.00 Z", fill: "#0A0C10" }),
      el("path", { fillRule: "evenodd", d: "M 80.0 50.5 A 30.5 30.5 0 1 0 19.0 50.5 A 30.5 30.5 0 1 0 80.0 50.5 Z M 72.5 45.7 A 18.2 18.2 0 1 1 36.1 45.7 A 18.2 18.2 0 1 1 72.5 45.7 Z", fill: "#FFFFFF" })
    );
  }

  function ToolbarGlyphIcon() {
    return el(
      "svg",
      { width: 20, height: 20, viewBox: "0 0 100 100", xmlns: "http://www.w3.org/2000/svg" },
      el("path", { fillRule: "evenodd", d: "M 80.0 50.5 A 30.5 30.5 0 1 0 19.0 50.5 A 30.5 30.5 0 1 0 80.0 50.5 Z M 72.5 45.7 A 18.2 18.2 0 1 1 36.1 45.7 A 18.2 18.2 0 1 1 72.5 45.7 Z", fill: "currentColor" })
    );
  }

  function Tip(props) {
    return el(
      "details",
      { className: "sai-sb-tip" },
      el("summary", { "aria-label": "Help" }, "?"),
      el("div", { className: "sai-sb-tip-box" }, props.text)
    );
  }

  function ShowInAISidebar() {
    const post = useSelect((select) => {
      const ed = select("core/editor");
      return {
        title: ed.getEditedPostAttribute("title") || "",
        content: ed.getEditedPostContent() || "",
        link: ed.getPermalink() || "",
      };
    }, []);

    const [summary, setSummary] = useState(null);
    const [auditState, setAuditState] = useState({ loading: false, data: null, error: "" });
    const [assetType, setAssetType] = useState("video_ai_gen_lite");
    const [estimate, setEstimate] = useState(null);
    const [genState, setGenState] = useState({ loading: false, data: null, error: "", actionUrl: "" });
    const [channels, setChannels] = useState([]);
    const [channelsNeedsStudio, setChannelsNeedsStudio] = useState(false);
    const [selectedChannels, setSelectedChannels] = useState({});
    const [asDraft, setAsDraft] = useState(true);
    const [pubState, setPubState] = useState({ loading: false, data: null, error: "", actionUrl: "" });
    const [decisions, setDecisions] = useState([]);

    useEffect(() => {
      if (!cfg.connected) return;
      apiFetch({ path: "/showinai/v1/summary" })
        .then((res) => setSummary(res?.site_id ? res : res?.data || null))
        .catch(() => {});
      apiFetch({ path: "/showinai/v1/channels" })
        .then((res) => {
          setChannels(res?.data?.channels || []);
          setChannelsNeedsStudio(false);
        })
        .catch(() => {
          setChannels([]);
          setChannelsNeedsStudio(true);
        });
      apiFetch({ path: "/showinai/v1/decisions" })
        .then((res) => setDecisions(res?.data?.decisions || res?.data?.items || []))
        .catch(() => {});
    }, []);

    useEffect(() => {
      if (!cfg.connected) return;
      const opt = ASSET_OPTIONS.find((o) => o.value === assetType);
      const body = { asset_type: assetType };
      if (opt && opt.duration) body.duration_seconds = opt.duration;
      apiFetch({ path: "/showinai/v1/content/estimate", method: "POST", data: body })
        .then((res) => setEstimate(res?.data || null))
        .catch(() => setEstimate(null));
    }, [assetType]);

    async function runAudit() {
      setAuditState({ loading: true, data: null, error: "" });
      try {
        const res = await apiFetch({
          path: "/showinai/v1/audit",
          method: "POST",
          data: {},
        });
        setAuditState({ loading: false, data: res?.data || res, error: "" });
      } catch (err) {
        setAuditState({ loading: false, data: null, error: err?.error?.message || err?.message || "Check failed" });
      }
    }

    async function runGenerate() {
      setGenState({ loading: true, data: null, error: "", actionUrl: "" });
      try {
        const opt = ASSET_OPTIONS.find((o) => o.value === assetType);
        const payload = {
          asset_type: assetType,
          topic: post.title || "WordPress Post Adaptation",
          brief: String(post.content || "").replace(/<[^>]+>/g, " ").slice(0, 1800),
        };
        if (opt && opt.duration) payload.duration_seconds = opt.duration;
        const res = await apiFetch({ path: "/showinai/v1/content/generate", method: "POST", data: payload });
        setGenState({ loading: false, data: res?.data || res, error: "", actionUrl: "" });
      } catch (err) {
        setGenState({
          loading: false,
          data: null,
          error: err?.error?.message || err?.message || "Generation failed",
          actionUrl: err?.error?.action_url || "",
        });
      }
    }

    async function runPublish() {
      const picked = Object.keys(selectedChannels).filter((k) => selectedChannels[k]);
      if (!picked.length) {
        setPubState({ loading: false, data: null, error: "Select at least one platform.", actionUrl: "" });
        return;
      }
      setPubState({ loading: true, data: null, error: "", actionUrl: "" });
      try {
        const res = await apiFetch({
          path: "/showinai/v1/publish",
          method: "POST",
          data: {
            channels: picked,
            title: post.title,
            body: post.content,
            canonical_url: post.link,
            draft: asDraft,
          },
        });
        setPubState({ loading: false, data: res?.data || res, error: "", actionUrl: "" });
      } catch (err) {
        setPubState({
          loading: false,
          data: null,
          error: err?.error?.message || err?.message || "Share failed",
          actionUrl: err?.error?.action_url || "",
        });
      }
    }

    if (!cfg.connected) {
      return el(
        PanelBody,
        { title: "ShowInAI", initialOpen: true },
        el("p", { className: "sai-sb-muted" }, "Connect your ShowInAI account to check AI readiness, create videos from posts, and share to social channels."),
        el(Button, { variant: "primary", className: "sai-sb-full-btn", href: cfg.settingsUrl }, "Connect ShowInAI")
      );
    }

    const siteLabel = cfg.siteDomain || cfg.siteId || "Connected";
    const vis = summary?.visibility || {};
    const rdy = summary?.readiness || {};
    const score = typeof rdy.score === "number" ? Math.max(0, Math.min(100, Math.round(rdy.score))) : null;
    const fmtPct = (v) => (typeof v === "number" ? `${v}%` : "--");

    const allTabs = [
      { name: "score", title: "AI Score" },
      { name: "share", title: "Share" },
      { name: "create", title: "Video & AI" },
    ];
    const enabledList = Array.isArray(cfg.enabledTabs) && cfg.enabledTabs.length ? cfg.enabledTabs : ["score", "share", "create"];
    const visibleTabs = allTabs.filter((t) => enabledList.includes(t.name));
    const renderTabBody = (tab) => {
          if (tab.name === "score") {
            const topIssues = Array.isArray(summary?.top_issues) ? summary.top_issues.slice(0, 3) : [];
            return el(
              PanelBody,
              { initialOpen: true },
              el(
                "div",
                { className: "sai-sb-head-row" },
                el("span", { className: "sai-sb-label" }, "AI Search Readiness"),
                el(Tip, { text: "Checks how well AI engines can crawl and cite your site. Running a check uses 0 credits." })
              ),
              el(
                "div",
                { className: "sai-sb-score-card" },
                el(
                  "div",
                  { className: "sai-sb-score-top" },
                  el("div", { className: "sai-sb-score-num" }, score !== null ? String(score) : "--", el("span", null, " / 100")),
                  el("span", { className: "sai-sb-muted", style: { margin: 0 } }, typeof rdy.open_blockers_count === "number" ? `${rdy.open_blockers_count} ${rdy.open_blockers_count === 1 ? "blocker" : "blockers"}` : "")
                ),
                el(
                  "div",
                  { className: "sai-sb-bar-track" },
                  el("div", { className: "sai-sb-bar-fill", style: { width: `${score !== null ? score : 0}%` } })
                ),
                el(
                  "div",
                  { className: "sai-sb-mini-row" },
                  el("div", { className: "sai-sb-mini" }, el("span", null, "Mentions"), el("strong", null, fmtPct(vis.mention_rate_pct))),
                  el("div", { className: "sai-sb-mini" }, el("span", null, "Citations"), el("strong", null, fmtPct(vis.citation_rate_pct)))
                )
              ),
              topIssues.length > 0 &&
                el(
                  "ul",
                  { className: "sai-sb-issues" },
                  topIssues.map((iss, idx) => {
                    const sev = String(iss.severity || "medium").toLowerCase();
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
                          el("span", null, iss.title)
                        ),
                        iss.fix && el("div", { className: "sai-sb-issue-fix" }, iss.fix)
                      )
                    );
                  })
                ),
              el(
                Button,
                { variant: "primary", className: "sai-sb-full-btn", onClick: runAudit, disabled: auditState.loading },
                auditState.loading ? el(Spinner) : "Run AI Check"
              ),
              auditState.error && el(Notice, { status: "error", isDismissible: false }, auditState.error),
              auditState.data &&
                el(
                  "div",
                  { className: "showinai-result-card" },
                  el("strong", null, "AI check started"),
                  el("p", null, `Status: ${auditState.data.status || "running"}`)
                )
            );
          }

          if (tab.name === "share") {
            return el(
              PanelBody,
              { initialOpen: true },
              el(
                "div",
                { className: "sai-sb-head-row" },
                el("span", { className: "sai-sb-label" }, "Share This Post"),
                el(Tip, { text: "Publish or save drafts of this post across your connected social and publishing channels." })
              ),
              channels.length > 0
                ? el(
                    Fragment,
                    null,
                    channels.map((ch) => {
                      const plat = ch.channel ? ch.channel.charAt(0).toUpperCase() + ch.channel.slice(1) : "";
                      const lbl = ch.display_label && ch.display_label.toLowerCase() !== String(ch.channel || "").toLowerCase()
                        ? `${plat} (${ch.display_label})`
                        : (ch.display_label || plat);
                      return el(CheckboxControl, {
                        key: ch.connection_id || ch.channel,
                        label: lbl,
                        checked: Boolean(selectedChannels[ch.channel]),
                        onChange: (checked) => setSelectedChannels((prev) => ({ ...prev, [ch.channel]: checked })),
                      });
                    }),
                    el(ToggleControl, { label: "Save as draft first", checked: asDraft, onChange: setAsDraft }),
                    el(
                      Button,
                      { variant: "primary", className: "sai-sb-full-btn", onClick: runPublish, disabled: pubState.loading },
                      pubState.loading ? el(Spinner) : "Share Post"
                    )
                  )
                : el(
                    "div",
                    { className: "sai-sb-channel-box" },
                    el("strong", null, channelsNeedsStudio ? "Publish via ShowInAI Studio" : "Connect your social channels"),
                    el(
                      "div",
                      { className: "sai-sb-platforms" },
                      POPULAR_PLATFORMS.map((p) => el("span", { key: p, className: "sai-sb-plat-pill" }, p))
                    ),
                    el(
                      Button,
                      { variant: "primary", className: "sai-sb-full-btn", href: cfg.dashboardUrl, target: "_blank", rel: "noopener noreferrer" },
                      channelsNeedsStudio ? "Open Publishing Studio →" : "Connect Channels →"
                    ),
                    el(
                      "div",
                      { className: "sai-sb-oss-foot" },
                      "Prefer free local publishing? ",
                      el(
                        "a",
                        { href: "https://postzebra.com/", target: "_blank", rel: "noopener noreferrer" },
                        "PostZebra CLI (MIT) →"
                      )
                    )
                  ),
              pubState.error &&
                el(
                  Notice,
                  { status: "error", isDismissible: false },
                  pubState.error,
                  pubState.actionUrl &&
                    el("div", { style: { marginTop: 6 } }, el("a", { href: pubState.actionUrl, target: "_blank", rel: "noopener noreferrer" }, "Upgrade Plan →"))
                ),
              pubState.data &&
                el(
                  "div",
                  { className: "showinai-result-card" },
                  el("strong", null, `Shared to ${(pubState.data.results || []).length} channels`),
                  (pubState.data.results || []).map((r) =>
                    el("p", { key: r.channel }, `${r.channel}: ${r.ok ? r.status : r.error || "failed"}`)
                  )
                )
            );
          }

          const credits = estimate?.estimated_credits ?? estimate?.credits ?? null;
          const remaining = estimate?.paid_credits_remaining ?? estimate?.credits_remaining ?? null;
          const remainingLabel = estimate && typeof estimate.paid_credits_remaining === "number" ? "paid left" : "left";
          const upgradeUrl = estimate?.billing_url || cfg.billingUrl || cfg.dashboardUrl;
          const isPlanLocked = estimate && estimate.capability_allowed === false;
          const isLowCredits = typeof credits === "number" && typeof remaining === "number" && remaining < credits;
          const needsUpgrade = Boolean(isPlanLocked || isLowCredits);
          return el(
            PanelBody,
            { initialOpen: true },
            el(
              "div",
              { className: "sai-sb-head-row" },
              el("span", { className: "sai-sb-label" }, "Repurpose This Post"),
              el(Tip, { text: "Turn this post into a short AI video, podcast audio, or social pack directly from your draft." })
            ),
            el(SelectControl, {
              label: "Format",
              value: assetType,
              options: ASSET_OPTIONS.map((o) => ({ label: o.label, value: o.value })),
              onChange: setAssetType,
            }),
            credits !== null &&
              el(
                "div",
                { className: "showinai-credit-meta" },
                el("span", null, `${credits} credits`),
                remaining !== null && el("span", null, `${Number(remaining).toLocaleString()} ${remainingLabel}`)
              ),
            needsUpgrade
              ? el(
                  "div",
                  { className: "sai-sb-lock-card" },
                  el("strong", null, isPlanLocked ? "Pro Plan Required" : "More Credits Needed"),
                  el("p", null, isPlanLocked ? "Upgrade your ShowInAI plan to generate this format." : `Needs ${credits} credits (${Number(remaining).toLocaleString()} left).`),
                  el(
                    Button,
                    { variant: "primary", className: "sai-sb-full-btn", href: upgradeUrl, target: "_blank", rel: "noopener noreferrer" },
                    "Upgrade to Unlock →"
                  )
                )
              : el(
                  Button,
                  { variant: "primary", className: "sai-sb-full-btn", onClick: runGenerate, disabled: genState.loading },
                  genState.loading ? el(Spinner) : "Create from This Post"
                ),
            genState.error &&
              el(
                Notice,
                { status: "error", isDismissible: false },
                genState.error,
                genState.actionUrl &&
                  el("div", { style: { marginTop: 6 } }, el("a", { href: genState.actionUrl, target: "_blank", rel: "noopener noreferrer" }, "Upgrade Plan →"))
              ),
              genState.data &&
                el(
                  "div",
                  { className: "showinai-result-card" },
                  el("strong", null, "Creation started"),
                  el("p", null, `Status: ${genState.data.status || "producing"}`),
                  el("p", null, el("a", { href: cfg.dashboardUrl, target: "_blank", rel: "noopener noreferrer" }, "View in Studio →"))
                )
            );
          };

    return el(
      Fragment,
      null,
      el(
        "div",
        { className: "sai-sb-status" },
        el("span", { className: "sai-sb-site" }, el(BrandMiniIcon), siteLabel),
        el("a", { href: cfg.dashboardUrl, target: "_blank", rel: "noopener noreferrer" }, "Dashboard →")
      ),
      decisions.length > 0 &&
        el(
          "div",
          { className: "showinai-brain-pill" },
          el("span", null, `${decisions.length} suggestions to review`),
          el("a", { href: cfg.dashboardUrl, target: "_blank", rel: "noopener noreferrer" }, "Review")
        ),
      visibleTabs.length === 1
        ? renderTabBody(visibleTabs[0])
        : el(TabPanel, { className: "showinai-tabs", tabs: visibleTabs }, renderTabBody)
    );
  }

  const sidebarTitle = cfg.sidebarTitle || "ShowInAI";
  registerPlugin("showinai-editor-sidebar", {
    icon: ToolbarGlyphIcon,
    render: function () {
      return el(
        Fragment,
        null,
        el(PluginSidebarMoreMenuItem, { target: "showinai-sidebar" }, sidebarTitle),
        el(PluginSidebar, { name: "showinai-sidebar", title: sidebarTitle }, el(ShowInAISidebar))
      );
    },
  });
})(window.wp);
