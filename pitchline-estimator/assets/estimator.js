/* Pitchline estimator. No libraries. The live price here uses the same maths
   as includes/class-pricing.php; the server works it out again on submit. */
(function () {
  "use strict";

  var PITCH_ART = {
    low: "M8 54 L60 40 L112 54",
    medium: "M8 54 L60 26 L112 54",
    steep: "M8 54 L60 6 L112 54",
  };
  var PITCH_TEXT = { low: "Low slope", medium: "Medium slope", steep: "Steep slope" };
  var PITCH_HELP = { low: "Easy to walk on", medium: "Most homes", steep: "Hard to stand on" };

  function money(n) {
    return "$" + Math.round(n).toLocaleString("en-US");
  }

  function clean(s, rates) {
    var clamp = function (v, lo, hi) { v = parseInt(v, 10) || 0; return Math.max(lo, Math.min(hi, v)); };
    return {
      area: clamp(s.area, 500, 12000),
      pitch: rates.pitch[s.pitch] ? s.pitch : "medium",
      material: rates.materials[s.material] ? s.material : "architectural",
      stories: String(clamp(s.stories, 1, 3)),
      tear_off: String(clamp(s.tear_off, 0, 2)),
      gutters: clamp(s.gutters, 0, 600),
      skylights: clamp(s.skylights, 0, 6),
      ridge_vent: !!s.ridge_vent,
    };
  }

  function estimate(i, rates) {
    var m = rates.materials[i.material];
    var lines = [[m.label + ", " + i.area.toLocaleString("en-US") + " sq ft", i.area * m.rate * rates.pitch[i.pitch] * rates.stories[i.stories]]];
    var tear = i.area * rates.tear_off[i.tear_off];
    if (tear > 0) lines.push(["Remove " + i.tear_off + " old " + (i.tear_off === "1" ? "layer" : "layers"), tear]);
    if (i.gutters > 0) lines.push(["Gutters, " + i.gutters + " ft", i.gutters * rates.gutter_per_ft]);
    if (i.skylights > 0) lines.push([i.skylights + (i.skylights === 1 ? " skylight" : " skylights"), i.skylights * rates.skylight_each]);
    if (i.ridge_vent) lines.push(["Ridge vent", +rates.ridge_vent]);
    lines.push(["Permit and disposal", +rates.permit]);
    var mid = 0;
    lines = lines.map(function (l) { var a = Math.round(l[1] * 100) / 100; mid += a; return { label: l[0], amount: a }; });
    var step = Math.max(1, rates.round_to | 0);
    return {
      low: Math.floor((mid * rates.low_factor) / step) * step,
      high: Math.ceil((mid * rates.high_factor) / step) * step,
      mid: mid, lines: lines, life: m.life,
    };
  }

  function h(tag, attrs, kids) {
    var el = document.createElement(tag);
    Object.keys(attrs || {}).forEach(function (k) {
      if (k === "text") el.textContent = attrs[k];
      else if (k === "html") el.innerHTML = attrs[k];
      else if (k.slice(0, 2) === "on") el.addEventListener(k.slice(2), attrs[k]);
      else el.setAttribute(k, attrs[k]);
    });
    (kids || []).forEach(function (c) { if (c) el.appendChild(typeof c === "string" ? document.createTextNode(c) : c); });
    return el;
  }

  function mount(root) {
    var cfg = JSON.parse(root.getAttribute("data-config") || "{}");
    var rates = cfg.rates;
    var state = { area: 2200, pitch: "medium", material: "architectural", stories: 1, tear_off: 1, gutters: 0, skylights: 0, ridge_vent: false };
    var panel, sent = false;

    function step(n, title, help, body) {
      return h("section", { class: "pl-step" }, [
        h("div", { class: "pl-step-head" }, [h("span", { class: "pl-step-n", text: String(n) }), h("div", {}, [h("h3", { text: title }), help ? h("p", { text: help }) : null])]),
        body,
      ]);
    }

    function choice(name, value, label, sub, art) {
      var id = "pl-" + name + "-" + value;
      var input = h("input", { type: "radio", name: "pl-" + name, id: id, value: value });
      if (String(state[name]) === String(value)) input.checked = true;
      input.addEventListener("change", function () { state[name] = value; update(); });
      return h("label", { class: "pl-choice pl-" + name + "-" + value, for: id }, [input, art || null, h("b", { text: label }), sub ? h("small", { text: sub }) : null]);
    }

    function roofArt(p) {
      var svg = '<svg viewBox="0 0 120 80" aria-hidden="true"><rect x="22" y="54" width="76" height="26" class="pl-wall"/><path d="' + PITCH_ART[p] + '" class="pl-roofline"/><path d="M60 ' + { low: 40, medium: 26, steep: 6 }[p] + ' L60 54" class="pl-dim"/></svg>';
      return h("span", { class: "pl-art", html: svg });
    }

    function counter(name, label, max, unit) {
      var out = h("output", { text: String(state[name]) });
      function set(v) { state[name] = Math.max(0, Math.min(max, v)); out.textContent = String(state[name]); update(); }
      return h("div", { class: "pl-counter" }, [
        h("span", { text: label }),
        h("button", { type: "button", "aria-label": "Fewer " + unit, onclick: function () { set(state[name] - (name === "gutters" ? 20 : 1)); } }, ["−"]),
        out,
        h("button", { type: "button", "aria-label": "More " + unit, onclick: function () { set(state[name] + (name === "gutters" ? 20 : 1)); } }, ["+"]),
      ]);
    }

    // 1. Roof size
    var areaOut = h("output", { class: "pl-area-out", text: state.area.toLocaleString("en-US") + " sq ft" });
    var area = h("input", { type: "range", min: "800", max: "6000", step: "50", value: String(state.area), "aria-label": "Roof area in square feet" });
    area.addEventListener("input", function () { state.area = +area.value; areaOut.textContent = state.area.toLocaleString("en-US") + " sq ft"; update(); });
    var stories = h("div", { class: "pl-seg", role: "radiogroup", "aria-label": "Stories" }, [1, 2, 3].map(function (n) { return choice("stories", n, n === 1 ? "1 story" : n + " stories"); }));
    var s1 = step(1, "How big is the roof?", "Not sure? A 2,000 sq ft home usually has about 2,300 sq ft of roof.", h("div", {}, [h("div", { class: "pl-area" }, [area, areaOut]), stories]));

    // 2. Pitch
    var s2 = step(2, "How steep is it?", null, h("div", { class: "pl-choices pl-pitches" }, ["low", "medium", "steep"].map(function (p) { return choice("pitch", p, PITCH_TEXT[p], PITCH_HELP[p], roofArt(p)); })));

    // 3. Material
    var s3 = step(3, "Which material?", null, h("div", { class: "pl-choices pl-materials" }, Object.keys(rates.materials).map(function (k) {
      return choice("material", k, rates.materials[k].label, "Lasts " + rates.materials[k].life, h("span", { class: "pl-swatch pl-swatch-" + k }));
    })));

    // 4. Extras
    var vent = h("input", { type: "checkbox", id: "pl-vent" });
    vent.addEventListener("change", function () { state.ridge_vent = vent.checked; update(); });
    var layers = h("div", { class: "pl-seg", role: "radiogroup", "aria-label": "Old layers to remove" }, [
      choice("tear_off", 0, "None"), choice("tear_off", 1, "1 layer"), choice("tear_off", 2, "2 layers"),
    ]);
    var s4 = step(4, "Anything else?", null, h("div", { class: "pl-extras" }, [
      h("div", { class: "pl-extra" }, [h("span", { text: "Old roof to tear off" }), layers]),
      counter("gutters", "New gutters (ft)", 600, "feet of gutter"),
      counter("skylights", "Skylights", 6, "skylights"),
      h("label", { class: "pl-check", for: "pl-vent" }, [vent, h("span", { text: "Add a ridge vent for better attic airflow" })]),
    ]));

    // 5. Contact
    var form = h("form", { class: "pl-contact", novalidate: "novalidate" });
    function field(name, label, type, auto, extra) {
      var input = h(type === "textarea" ? "textarea" : "input", Object.assign({ name: name, id: "pl-f-" + name, autocomplete: auto || "off" }, type === "textarea" ? { rows: "2" } : { type: type }, extra || {}));
      return h("p", { class: "pl-field pl-field-" + name }, [h("label", { for: "pl-f-" + name, text: label }), input, h("span", { class: "pl-err", "aria-live": "polite" })]);
    }
    var when = h("select", { name: "timeframe", id: "pl-f-timeframe" }, [
      h("option", { value: "asap", text: "As soon as possible" }), h("option", { value: "soon", text: "In 1 to 3 months" }), h("option", { value: "research", text: "Just researching" }),
    ]);
    [field("name", "Your name", "text", "name"), field("email", "Email", "email", "email"), field("phone", "Phone (optional)", "tel", "tel"),
      field("zip", "ZIP code", "text", "postal-code", { inputmode: "numeric", maxlength: "5" }),
      h("p", { class: "pl-field" }, [h("label", { for: "pl-f-timeframe", text: "When do you need it?" }), when]),
      field("notes", "Anything we should know? (optional)", "textarea"),
      h("p", { class: "pl-hp", "aria-hidden": "true" }, [h("label", { text: "Website" }), h("input", { name: "website", tabindex: "-1", autocomplete: "off" })]),
    ].forEach(function (el) { form.appendChild(el); });
    var formMsg = h("p", { class: "pl-form-msg", role: "alert" });
    form.addEventListener("input", function (e) {
      var wrap = e.target.closest(".pl-field");
      if (wrap && wrap.classList.contains("pl-bad")) { wrap.classList.remove("pl-bad"); wrap.querySelector(".pl-err").textContent = ""; }
    });
    var submit = h("button", { type: "submit", class: "pl-send" }, ["Send me this estimate"]);
    form.appendChild(formMsg);
    form.appendChild(submit);
    var s5 = step(5, "Where should we send it?", "A local roofer checks every estimate in person before you commit to anything.", form);

    form.addEventListener("submit", function (e) {
      e.preventDefault();
      if (sent) return;
      form.querySelectorAll(".pl-err").forEach(function (x) { x.textContent = ""; });
      form.querySelectorAll(".pl-bad").forEach(function (x) { x.classList.remove("pl-bad"); });
      formMsg.textContent = "";
      var data = {};
      new FormData(form).forEach(function (v, k) { data[k] = String(v).trim(); });
      data.roof = clean(state, rates);
      data.source = cfg.source || window.location.href;
      submit.disabled = true;
      submit.textContent = "Sending";
      fetch(cfg.endpoint, { method: "POST", headers: { "Content-Type": "application/json", "X-WP-Nonce": cfg.nonce }, body: JSON.stringify(data) })
        .then(function (r) { return r.json().then(function (b) { return { status: r.status, body: b }; }); })
        .then(function (res) {
          if (res.status === 200 && res.body.ok) { sent = true; thanks(res.body); return; }
          var fields = res.body && res.body.data && res.body.data.fields;
          if (fields) Object.keys(fields).forEach(function (k) {
            var wrap = form.querySelector(".pl-field-" + k);
            if (wrap) { wrap.classList.add("pl-bad"); wrap.querySelector(".pl-err").textContent = fields[k]; }
          });
          formMsg.textContent = (res.body && res.body.message) || "Something went wrong. Please try again.";
        })
        .catch(function () { formMsg.textContent = "We could not reach the server. Please try again or call us."; })
        .then(function () { if (!sent) { submit.disabled = false; submit.textContent = "Send me this estimate"; } });
    });

    // Live ballpark panel
    var range = h("p", { class: "pl-range" });
    var mini = h("div", { class: "pl-mini", "aria-hidden": "true" });
    var squares = h("p", { class: "pl-squares" });
    var list = h("ul", { class: "pl-lines" });
    var life = h("p", { class: "pl-life" });
    panel = h("aside", { class: "pl-panel", "aria-live": "polite" }, [
      h("p", { class: "pl-panel-label", text: "Your ballpark" }), range, squares, list, life,
      h("p", { class: "pl-fine", text: "Installed price including labor, underlayment, flashing and cleanup. The final price comes after a free inspection." }),
    ]);

    function update() {
      var i = clean(state, rates), e = estimate(i, rates);
      range.innerHTML = "";
      range.appendChild(h("span", { text: money(e.low) }));
      range.appendChild(h("i", { text: "to" }));
      range.appendChild(h("span", { text: money(e.high) }));
      mini.textContent = "Ballpark " + money(e.low) + " to " + money(e.high);
      squares.textContent = (i.area / 100).toFixed(1) + " roofing squares, " + PITCH_TEXT[i.pitch].toLowerCase() + ", " + (i.stories === "1" ? "1 story" : i.stories + " stories");
      list.innerHTML = "";
      e.lines.forEach(function (l) { list.appendChild(h("li", {}, [h("span", { text: l.label }), h("b", { text: money(l.amount) })])); });
      life.textContent = rates.materials[i.material].label + " usually lasts " + e.life + ".";
    }

    function thanks(body) {
      var e = body.estimate;
      form.replaceWith(h("div", { class: "pl-thanks" }, [
        h("h3", { text: "Thanks, " + (body.first_name || "we have it") + "." }),
        h("p", { text: "We emailed you a copy of your " + money(e.low) + " to " + money(e.high) + " estimate. " + (cfg.company || "We") + " will call within one business day to book a free roof inspection." }),
        cfg.phone ? h("p", { text: "In a hurry? Call " + cfg.phone + "." }) : null,
      ]));
    }

    root.innerHTML = "";
    root.appendChild(h("header", { class: "pl-head" }, [
      h("h2", { text: cfg.title || "What will a new roof cost?" }),
      h("p", { text: "Five quick questions. The price updates as you go, and nothing is sent until you ask for it." }),
    ]));
    root.appendChild(h("div", { class: "pl-body" }, [mini, h("div", { class: "pl-steps" }, [s1, s2, s3, s4, s5]), panel]));
    update();
  }

  function boot() { document.querySelectorAll(".pl-estimator[data-config]").forEach(mount); }
  if (document.readyState === "loading") document.addEventListener("DOMContentLoaded", boot);
  else boot();
})();
