/**
 * Gutenberg Block Editor Sidebar Controller.
 *
 * Manages editor state, REST API orchestration (`showinai/v1/*`), and status polling
 * while delegating rules to `window.ShowInAIStudioRules` and rendering to `window.ShowInAIEditorTabs`.
 */
(function (wp, rules, tabsUi) {
  "use strict";

  const { registerPlugin } = wp.plugins;
  const editorPkg = wp.editor && wp.editor.PluginSidebar ? wp.editor : wp.editPost;
  const { PluginSidebar, PluginSidebarMoreMenuItem } = editorPkg;
  const { createElement: el, Fragment, useEffect, useRef, useState } = wp.element;
  const { Button, PanelBody, TabPanel } = wp.components;
  const { useSelect } = wp.data;
  const apiFetch = wp.apiFetch;
  const cfg = window.showinaiEditor || {};

  function safeHttpUrl(raw, fallback) {
    try {
      const u = new URL(String(raw || "").trim());
      if (u.protocol === "https:" || u.protocol === "http:") return u.href;
    } catch {}
    return fallback || "";
  }

  function resolveCanonicalUrl(post) {
    if (post.status !== "publish" || !post.link) return "";
    try {
      const u = new URL(post.link);
      if (u.protocol !== "https:" || u.port) return "";
      if (u.hostname === "localhost" || /^\d+\.\d+\.\d+\.\d+$/.test(u.hostname) || u.hostname.includes(":")) return "";
      if (u.searchParams.has("p") || u.searchParams.has("preview")) return "";
      return u.toString();
    } catch {
      return "";
    }
  }

  function ShowInAISidebar() {
    const post = useSelect((select) => {
      const ed = select("core/editor");
      return {
        title: ed.getEditedPostAttribute("title") || "",
        content: ed.getEditedPostContent() || "",
        link: ed.getPermalink() || "",
        status: ed.getEditedPostAttribute("status") || "",
      };
    }, []);

    const enabledList = Array.isArray(cfg.enabledTabs) && cfg.enabledTabs.length ? cfg.enabledTabs : ["score", "share", "create"];

    const [summary, setSummary] = useState(null);
    const [auditState, setAuditState] = useState({ loading: false, data: null, error: "" });
    const [assetType, setAssetType] = useState("video_ai_gen_lite");
    const [estimate, setEstimate] = useState(null);
    const [genState, setGenState] = useState({ loading: false, data: null, error: "", actionUrl: "" });
    const [channels, setChannels] = useState([]);
    const [channelsSetupUrl, setChannelsSetupUrl] = useState("");
    const [channelsNeedsStudio, setChannelsNeedsStudio] = useState(false);
    const [selectedChannels, setSelectedChannels] = useState({});
    const [asDraft, setAsDraft] = useState(true);
    const [pubState, setPubState] = useState({ loading: false, data: null, error: "", actionUrl: "" });
    const [decisionsMeta, setDecisionsMeta] = useState({ count: 0, reviewUrl: "" });

    const mountedRef = useRef(true);
    const auditBusyRef = useRef(false);
    const genBusyRef = useRef(false);
    const pubBusyRef = useRef(false);

    useEffect(() => {
      mountedRef.current = true;
      return () => {
        mountedRef.current = false;
      };
    }, []);

    useEffect(() => {
      if (!cfg.connected) return;
      const controller = new AbortController();
      if (enabledList.includes("score")) {
        apiFetch({ path: "/showinai/v1/summary", signal: controller.signal })
          .then((res) => {
            if (mountedRef.current) setSummary(res?.site_id ? res : res?.data || null);
          })
          .catch(() => {});
        apiFetch({ path: "/showinai/v1/decisions", signal: controller.signal })
          .then((res) => {
            if (!mountedRef.current) return;
            const d = res?.data || {};
            const items = d.decisions || d.items || [];
            const cnt = typeof d.pending_count === "number" ? d.pending_count : items.length;
            setDecisionsMeta({ count: cnt, reviewUrl: d.review_url || "" });
          })
          .catch(() => {});
      }
      if (enabledList.includes("share")) {
        apiFetch({ path: "/showinai/v1/channels", signal: controller.signal })
          .then((res) => {
            if (!mountedRef.current) return;
            setChannels(res?.data?.channels || []);
            if (res?.data?.channels_setup_url) setChannelsSetupUrl(res.data.channels_setup_url);
            setChannelsNeedsStudio(false);
          })
          .catch(() => {
            if (!mountedRef.current || controller.signal.aborted) return;
            setChannels([]);
            setChannelsNeedsStudio(true);
          });
      }
      return () => controller.abort();
    }, []);

    useEffect(() => {
      if (!cfg.connected || !enabledList.includes("create")) return;
      const controller = new AbortController();
      const body = { asset_type: assetType };
      if (rules.ASSET_DURATIONS[assetType]) body.duration_seconds = rules.ASSET_DURATIONS[assetType];
      apiFetch({ path: "/showinai/v1/content/estimate", method: "POST", data: body, signal: controller.signal })
        .then((res) => {
          if (mountedRef.current) setEstimate(res?.data || null);
        })
        .catch(() => {
          if (mountedRef.current && !controller.signal.aborted) setEstimate(null);
        });
      return () => controller.abort();
    }, [assetType]);

    async function runAudit() {
      if (auditBusyRef.current) return;
      auditBusyRef.current = true;
      setAuditState({ loading: true, data: null, error: "" });
      try {
        const res = await apiFetch({ path: "/showinai/v1/audit", method: "POST", data: {} });
        if (!mountedRef.current) return;
        const d = res?.data || res;
        const aid = d?.audit_id || d?.task_id;
        setAuditState({ loading: Boolean(aid), data: d, error: "" });
        if (!aid) return;
        const result = await rules.pollStatusLoop(
          async () => {
            if (!mountedRef.current) return null;
            const r = await apiFetch({ path: `/showinai/v1/audit/${encodeURIComponent(aid)}` });
            return r?.data || r || {};
          },
          { maxAttempts: 8, intervalMs: 2500, doneStates: ["completed", "succeeded"] },
        );
        if (!mountedRef.current) return;
        if (result.outcome === "done") {
          setAuditState({ loading: false, data: result.data, error: "" });
          apiFetch({ path: "/showinai/v1/summary" })
            .then((sr) => {
              if (mountedRef.current) setSummary(sr?.site_id ? sr : sr?.data || null);
            })
            .catch(() => {});
        } else if (result.outcome === "failed") {
          const msg = result.data?.error_message || result.data?.error || (result.status === "cancelled" ? "Check cancelled" : "Check failed");
          setAuditState({ loading: false, data: null, error: msg });
        } else {
          setAuditState((prev) => ({ ...prev, loading: false }));
        }
      } catch (err) {
        if (mountedRef.current) {
          setAuditState({ loading: false, data: null, error: err?.error?.message || err?.message || "Check failed" });
        }
      } finally {
        auditBusyRef.current = false;
      }
    }

    async function runGenerate() {
      if (genBusyRef.current) return;
      genBusyRef.current = true;
      setGenState({ loading: true, data: null, error: "", actionUrl: "" });
      try {
        const payload = {
          asset_type: assetType,
          topic: rules.normalizeTopic(post.title, "WordPress Post", "WordPress Post Adaptation", 240),
          brief: String(post.content || "").replace(/<[^>]+>/g, " ").replace(/\s+/g, " ").trim().slice(0, 1800),
        };
        if (rules.ASSET_DURATIONS[assetType]) payload.duration_seconds = rules.ASSET_DURATIONS[assetType];
        const res = await apiFetch({ path: "/showinai/v1/content/generate", method: "POST", data: payload });
        if (!mountedRef.current) return;
        const d = res?.data || res;
        setGenState({ loading: Boolean(d?.order_id), data: d, error: "", actionUrl: "" });
        if (!d?.order_id) return;
        const result = await rules.pollStatusLoop(
          async () => {
            if (!mountedRef.current) return null;
            const r = await apiFetch({ path: `/showinai/v1/content/${encodeURIComponent(d.order_id)}` });
            return r?.data || r || {};
          },
          {
            maxAttempts: 8,
            intervalMs: 3000,
            onTick: (tickData, st) => {
              if (mountedRef.current && !["failed", "error", "cancelled"].includes(st)) {
                setGenState((prev) => ({
                  ...prev,
                  data: { ...(prev.data || {}), ...tickData },
                  loading: !["ready", "completed", "succeeded"].includes(st),
                }));
              }
            },
          },
        );
        if (!mountedRef.current) return;
        if (result.outcome === "failed") {
          const msg = result.data?.error_message || result.data?.error || (result.status === "cancelled" ? "Creation cancelled" : "Creation failed");
          setGenState({ loading: false, data: null, error: msg, actionUrl: "" });
        } else if (result.outcome !== "done") {
          setGenState((prev) => ({ ...prev, loading: false }));
        }
      } catch (err) {
        if (mountedRef.current) {
          setGenState({
            loading: false,
            data: null,
            error: err?.error?.message || err?.message || "Generation failed",
            actionUrl: err?.error?.action_url || "",
          });
        }
      } finally {
        genBusyRef.current = false;
      }
    }

    async function runPublish() {
      if (pubBusyRef.current) return;
      const picked = Object.keys(selectedChannels).filter((k) => selectedChannels[k]);
      if (!picked.length) {
        setPubState({ loading: false, data: null, error: "Select at least one platform.", actionUrl: "" });
        return;
      }
      if (!String(post.content || "").trim()) {
        setPubState({ loading: false, data: null, error: "Post content cannot be empty.", actionUrl: "" });
        return;
      }
      const sendDraft = rules.allSelectedSupportDraft(channels, picked) && asDraft;
      const canonical = resolveCanonicalUrl(post);
      pubBusyRef.current = true;
      setPubState({ loading: true, data: null, error: "", actionUrl: "" });
      try {
        const bodyPayload = {
          channels: picked,
          title: post.title,
          body: post.content,
          draft: sendDraft,
        };
        if (canonical) bodyPayload.canonical_url = canonical;
        const res = await apiFetch({ path: "/showinai/v1/publish", method: "POST", data: bodyPayload });
        if (mountedRef.current) {
          setPubState({ loading: false, data: res?.data || res, error: "", actionUrl: "" });
        }
      } catch (err) {
        if (mountedRef.current) {
          setPubState({
            loading: false,
            data: null,
            error: err?.error?.message || err?.message || "Share failed",
            actionUrl: err?.error?.action_url || "",
          });
        }
      } finally {
        pubBusyRef.current = false;
      }
    }

    if (!cfg.connected) {
      return el(
        PanelBody,
        { title: "ShowInAI", initialOpen: true },
        el("p", { className: "sai-sb-muted" }, "Connect your ShowInAI account to check AI readiness, create videos from posts, and share to social channels."),
        el(Button, { variant: "primary", className: "sai-sb-full-btn", href: cfg.settingsUrl }, "Connect ShowInAI"),
      );
    }

    const siteLabel = cfg.siteDomain || cfg.siteId || "Connected";
    const visibleTabs = [
      { name: "score", title: "AI Score" },
      { name: "share", title: "Share" },
      { name: "create", title: "Video & AI" },
    ].filter((t) => enabledList.includes(t.name));

    const renderTabBody = (tab) => {
      if (tab.name === "score") {
        return tabsUi.renderScoreTab({ summary, auditState, runAudit });
      }
      if (tab.name === "share") {
        return tabsUi.renderShareTab({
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
        });
      }
      return tabsUi.renderCreateTab({ cfg, assetType, setAssetType, estimate, genState, runGenerate });
    };

    return el(
      Fragment,
      null,
      el(
        "div",
        { className: "sai-sb-status" },
        el("span", { className: "sai-sb-site" }, el(tabsUi.BrandMiniIcon), siteLabel),
        el("a", { href: safeHttpUrl(cfg.dashboardUrl, rules.DEFAULT_DASHBOARD_URL), target: "_blank", rel: "noopener noreferrer" }, "Dashboard →"),
      ),
      decisionsMeta.count > 0 &&
        el(
          "div",
          { className: "showinai-brain-pill" },
          el("span", null, `${decisionsMeta.count} suggestions to review`),
          el("a", { href: safeHttpUrl(decisionsMeta.reviewUrl, safeHttpUrl(cfg.dashboardUrl, rules.DEFAULT_DASHBOARD_URL)), target: "_blank", rel: "noopener noreferrer" }, "Review"),
        ),
      visibleTabs.length === 1
        ? renderTabBody(visibleTabs[0])
        : el(TabPanel, { className: "showinai-tabs", tabs: visibleTabs }, renderTabBody),
    );
  }

  const sidebarTitle = cfg.sidebarTitle || "ShowInAI";
  registerPlugin("showinai-editor-sidebar", {
    icon: tabsUi.ToolbarGlyphIcon,
    render: function () {
      return el(
        Fragment,
        null,
        el(PluginSidebarMoreMenuItem, { target: "showinai-sidebar" }, sidebarTitle),
        el(PluginSidebar, { name: "showinai-sidebar", title: sidebarTitle }, el(ShowInAISidebar)),
      );
    },
  });
})(window.wp, window.ShowInAIStudioRules, window.ShowInAIEditorTabs);
