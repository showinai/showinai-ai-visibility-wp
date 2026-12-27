/**
 * ShowInAI Studio Client Rules — Single Source of Truth (SSOT)
 *
 * Pure, zero-dependency, browser- and Node-compatible rules shared identically across
 * Chrome/Firefox Extensions, WordPress Block Editor Sidebar, Shopify Embedded App,
 * and CMS Embed Shells.
 *
 * Synced byte-for-byte into self-contained store packages and verified by `ci_guard.mjs` Gate 6.
 */
(function (root) {
  "use strict";

  const DEFAULT_API_BASE = "https://api.showinai.com";
  const DEFAULT_DASHBOARD_URL = "https://www.showinai.com/dashboard";
  const DEFAULT_BILLING_URL = "https://www.showinai.com/dashboard/settings/billing";
  const DEFAULT_CHANNELS_URL = "https://www.showinai.com/dashboard/settings/channels";

  const ASSET_CATALOG = Object.freeze([
    Object.freeze({ value: "video_ai_gen_lite", label: "Short Video (5s)", duration: 5 }),
    Object.freeze({ value: "video_standard", label: "Explainer Video (60s)", duration: 60 }),
    Object.freeze({ value: "podcast_standard", label: "Podcast Audio (3m)", duration: 180 }),
    Object.freeze({ value: "social_post", label: "Social Post Pack", duration: 0 }),
    Object.freeze({ value: "article_deep", label: "Deep GEO Article", duration: 0 }),
  ]);

  const ASSET_DURATIONS = Object.freeze({
    video_ai_gen_lite: 5,
    video_standard: 60,
    podcast_standard: 180,
  });

  const POPULAR_PLATFORMS = Object.freeze([
    "LinkedIn",
    "Medium",
    "Dev.to",
    "X",
    "Reddit",
    "Facebook",
    "Bluesky",
    "Telegram",
  ]);

  const MEDIA_REQUIRED_CHANNELS = Object.freeze(["instagram", "pinterest"]);
  const MEDIA_REQUIRED_SET = new Set(MEDIA_REQUIRED_CHANNELS);
  const MYSHOPIFY_DOMAIN_RE = /^[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.myshopify\.com$/i;

  function isMediaRequiredChannel(channel) {
    return MEDIA_REQUIRED_SET.has(String(channel || "").trim().toLowerCase());
  }

  function isValidMyShopifyDomain(raw) {
    return MYSHOPIFY_DOMAIN_RE.test(String(raw || "").trim().toLowerCase());
  }

  function makeIdempotencyKey(prefix) {
    const clean = String(prefix || "sai")
      .replace(/[^a-zA-Z0-9_-]/g, "")
      .slice(0, 20) || "sai";
    const rand =
      typeof root.crypto?.randomUUID === "function"
        ? root.crypto.randomUUID().replace(/-/g, "")
        : `${Date.now().toString(36)}${Math.random().toString(36).slice(2, 14)}`;
    return `${clean}_${rand}`.slice(0, 128);
  }

  function sanitizeHttpUrl(raw, fallback) {
    const fb = typeof fallback === "string" ? fallback : "";
    try {
      const s = String(raw || "").trim();
      if (!s) return fb;
      const u = new URL(s);
      if (u.protocol !== "https:" && u.protocol !== "http:") return fb;
      if (u.username || u.password) return fb;
      return u.href;
    } catch {
      return fb;
    }
  }

  function normalizeHost(raw) {
    try {
      const s = String(raw || "").trim();
      if (!s) return "";
      const u = new URL(/^https?:\/\//i.test(s) ? s : `https://${s}`);
      return u.hostname.toLowerCase().replace(/^www\./, "");
    } catch {
      return "";
    }
  }

  function resolveScopedSiteId(sites, urlHint) {
    const list = Array.isArray(sites) ? sites : [];
    if (!list.length) return null;
    const host = normalizeHost(urlHint);
    if (host) {
      const exact = list.find(
        (s) => normalizeHost(s?.normalized_domain || s?.domain || s?.url) === host,
      );
      if (exact && exact.site_id) return exact.site_id;
    }
    if (list.length === 1 && list[0]?.site_id) {
      return list[0].site_id;
    }
    return null;
  }

  function normalizeTopic(rawTopic, fallbackSuffix, fallbackDefault, maxLen) {
    const limit = typeof maxLen === "number" && maxLen > 0 ? maxLen : 400;
    const trimmed = String(rawTopic || "").trim();
    const chars = Array.from(trimmed);
    if (chars.length >= 5) {
      return chars.slice(0, limit).join("");
    }
    if (trimmed) {
      return Array.from(`${trimmed} — ${fallbackSuffix || "Page Adaptation"}`)
        .slice(0, limit)
        .join("");
    }
    return fallbackDefault || "Page Adaptation";
  }

  function formatChannelLabel(ch, opts) {
    const includePrefix = Boolean(opts && opts.includePlatformPrefix);
    const channelName = String(ch?.channel || "");
    const displayLabel = String(ch?.display_label || "");
    const needsMedia = isMediaRequiredChannel(channelName);
    let baseText = displayLabel || channelName;
    if (includePrefix && channelName) {
      const plat = channelName.charAt(0).toUpperCase() + channelName.slice(1);
      baseText =
        displayLabel && displayLabel.toLowerCase() !== channelName.toLowerCase()
          ? `${plat} (${displayLabel})`
          : displayLabel || plat;
    }
    return needsMedia ? `${baseText} (media required)` : baseText;
  }

  function allSelectedSupportDraft(loadedChannels, selectedNames) {
    const list = Array.isArray(loadedChannels) ? loadedChannels : [];
    const picked = Array.isArray(selectedNames) ? selectedNames : [];
    return (
      picked.length > 0 &&
      picked.every((name) => {
        const matches = list.filter((c) => c.channel === name);
        return matches.length > 0 && matches.every((c) => c.supports_draft === true);
      })
    );
  }

  function evaluateDraftPolicy(loadedChannels, selectedNames, draftPreferred) {
    const list = Array.isArray(loadedChannels) ? loadedChannels : [];
    const selectedSet = new Set(Array.isArray(selectedNames) ? selectedNames : []);
    const selectedMeta = list.filter((c) => selectedSet.has(c.channel));
    const unsupported = selectedMeta.filter((c) => c.supports_draft !== true);
    const allLoadedSupportDraft =
      list.length > 0 && list.every((c) => c.supports_draft === true);
    const canDraft =
      selectedMeta.length > 0 ? unsupported.length === 0 : allLoadedSupportDraft;
    const effectiveDraft = canDraft && Boolean(draftPreferred);

    let hintText = "";
    if (selectedMeta.length > 0 && unsupported.length > 0) {
      const names = unsupported.map((c) => c.display_label || c.channel).join(", ");
      const verb = unsupported.length === 1 ? "does" : "do";
      hintText = `Draft mode disabled: ${names} ${verb} not support drafts (publishes immediately).`;
    } else if (selectedMeta.length === 0 && list.length > 0 && !allLoadedSupportDraft) {
      hintText = "Draft mode is available only when all selected channels support drafts.";
    }

    return {
      canDraft,
      effectiveDraft,
      unsupported,
      hintText,
    };
  }

  function evaluateCreditLock(estimateData, fallbackBillingUrl) {
    const safeFallbackBilling = sanitizeHttpUrl(fallbackBillingUrl, DEFAULT_BILLING_URL);
    const d = estimateData && typeof estimateData === "object" ? estimateData : null;
    if (!d) {
      return {
        cost: null,
        remaining: null,
        remainingSuffix: "left",
        locked: false,
        reason: "",
        title: "",
        message: "",
        billingUrl: safeFallbackBilling,
      };
    }
    const cost =
      Number.isFinite(d.estimated_credits)
        ? d.estimated_credits
        : Number.isFinite(d.credits)
          ? d.credits
          : null;
    const hasPaidField = Number.isFinite(d.paid_credits_remaining);
    const remaining = hasPaidField
      ? d.paid_credits_remaining
      : Number.isFinite(d.credits_remaining)
        ? d.credits_remaining
        : null;
    const remainingSuffix = hasPaidField ? "paid left" : "left";

    const planLocked = d.capability_allowed === false;
    const overCallCap = d.within_call_cap === false;
    const lowCredits =
      cost !== null && remaining !== null && remaining < cost;
    const locked = Boolean(planLocked || overCallCap || lowCredits);

    let reason = "";
    let title = "";
    let message = "";
    if (planLocked) {
      reason = "plan_locked";
      title = "Pro Plan Required";
      message = "Upgrade your ShowInAI plan to unlock this format.";
    } else if (overCallCap) {
      const capLimit = Number.isFinite(d.max_credits_per_call) ? d.max_credits_per_call : 300;
      reason = "over_call_cap";
      title = "Per-Call Credit Cap Exceeded";
      message = `Requires ${cost} credits (plan cap: ${capLimit} credits per call).`;
    } else if (lowCredits) {
      reason = "low_credits";
      title = "More Credits Needed";
      message = `Requires ${cost} credits (${Number(remaining).toLocaleString()} ${remainingSuffix}).`;
    }

    return {
      cost,
      remaining,
      remainingSuffix,
      locked,
      reason,
      title,
      message,
      billingUrl: sanitizeHttpUrl(d.billing_url, safeFallbackBilling),
    };
  }

  function summarizePublishResults(results) {
    const list = Array.isArray(results) ? results : [];
    const okCount = list.filter((r) => r && r.ok).length;
    const allFailed = list.length > 0 && okCount === 0;
    const summary = list
      .map((r) => `${r.channel}: ${r.ok ? r.status : r.error || "failed"}`)
      .join(" · ");
    return {
      okCount,
      total: list.length,
      allFailed,
      summary,
    };
  }

  async function pollStatusLoop(fetchStatusFn, opts) {
    const cfg = opts || {};
    const rawMax = Number(cfg.maxAttempts);
    const maxAttempts =
      Number.isFinite(rawMax) && rawMax > 0 ? Math.min(Math.floor(rawMax), 120) : 8;
    const rawInterval = Number(cfg.intervalMs);
    const intervalMs =
      Number.isFinite(rawInterval) && rawInterval > 0
        ? Math.min(Math.max(Math.floor(rawInterval), 1), 60000)
        : 2500;
    const signal = cfg.signal && typeof cfg.signal === "object" ? cfg.signal : null;
    const doneStates = new Set(cfg.doneStates || ["completed", "succeeded", "ready"]);
    const failStates = new Set(cfg.failStates || ["failed", "error", "cancelled"]);

    const sleepWithSignal = (ms) =>
      new Promise((resolve) => {
        if (signal && signal.aborted) {
          resolve();
          return;
        }
        let timer = null;
        const onAbort = () => {
          if (timer !== null) clearTimeout(timer);
          resolve();
        };
        timer = setTimeout(() => {
          if (signal && typeof signal.removeEventListener === "function") {
            signal.removeEventListener("abort", onAbort);
          }
          resolve();
        }, ms);
        if (signal && typeof signal.addEventListener === "function") {
          signal.addEventListener("abort", onAbort, { once: true });
        }
      });

    for (let i = 0; i < maxAttempts; i += 1) {
      if (signal && signal.aborted) {
        return { outcome: "aborted", data: null };
      }
      await sleepWithSignal(intervalMs);
      if (signal && signal.aborted) {
        return { outcome: "aborted", data: null };
      }
      try {
        const data = await fetchStatusFn();
        if (signal && signal.aborted) {
          return { outcome: "aborted", data: null };
        }
        if (!data || typeof data !== "object") {
          return { outcome: "aborted", data: null };
        }
        const st = String(data.status || "").toLowerCase();
        if (typeof cfg.onTick === "function") {
          cfg.onTick(data, st);
        }
        if (doneStates.has(st)) {
          return { outcome: "done", status: st, data };
        }
        if (failStates.has(st)) {
          return { outcome: "failed", status: st, data };
        }
      } catch (err) {
        return { outcome: "error", error: err, data: null };
      }
    }
    return { outcome: "timeout", data: null };
  }

  function renderStatusCard(el, title, detail, opts) {
    if (!el) return;
    const cfg = opts || {};
    const baseClass = cfg.baseClass || "status";
    const errorClass = cfg.errorClass || "is-err";
    el.hidden = false;
    el.className = cfg.error ? `${baseClass} ${errorClass}` : baseClass;
    el.textContent = "";
    const strong = el.ownerDocument.createElement("strong");
    strong.textContent = title;
    el.appendChild(strong);
    if (detail) {
      const p = el.ownerDocument.createElement("div");
      p.style.marginTop = "4px";
      p.textContent = detail;
      el.appendChild(p);
    }
    const safeActionUrl = sanitizeHttpUrl(cfg.actionUrl, "");
    if (safeActionUrl) {
      const wrap = el.ownerDocument.createElement("div");
      wrap.style.marginTop = "6px";
      const a = el.ownerDocument.createElement("a");
      a.href = safeActionUrl;
      a.target = "_blank";
      a.rel = "noopener noreferrer";
      a.textContent = cfg.actionLabel || "Open in ShowInAI →";
      wrap.appendChild(a);
      el.appendChild(wrap);
    }
  }

  root.ShowInAIStudioRules = Object.freeze({
    DEFAULT_API_BASE,
    DEFAULT_DASHBOARD_URL,
    DEFAULT_BILLING_URL,
    DEFAULT_CHANNELS_URL,
    ASSET_CATALOG,
    ASSET_DURATIONS,
    POPULAR_PLATFORMS,
    MEDIA_REQUIRED_CHANNELS,
    isMediaRequiredChannel,
    isValidMyShopifyDomain,
    makeIdempotencyKey,
    sanitizeHttpUrl,
    normalizeHost,
    resolveScopedSiteId,
    normalizeTopic,
    formatChannelLabel,
    allSelectedSupportDraft,
    evaluateDraftPolicy,
    evaluateCreditLock,
    summarizePublishResults,
    pollStatusLoop,
    renderStatusCard,
  });
})(typeof globalThis !== "undefined" ? globalThis : window);
