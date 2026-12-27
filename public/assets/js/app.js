// SpreeMart: small progressive enhancements. Every feature also works without JS.

document.addEventListener("DOMContentLoaded", () => {
  // Mobile category menu
  const toggle = document.querySelector("[data-menu-toggle]");
  const menu = document.querySelector("[data-menu]");
  toggle?.addEventListener("click", () => {
    const open = menu.classList.toggle("open");
    toggle.setAttribute("aria-expanded", String(open));
  });

  // Close the account dropdown when clicking elsewhere or pressing Escape
  const account = document.querySelector(".account-menu");
  document.addEventListener("click", (e) => {
    if (account?.open && !account.contains(e.target)) account.open = false;
  });
  document.addEventListener("keydown", (e) => {
    if (e.key === "Escape" && account) account.open = false;
  });

  // Auto-dismiss toasts
  document.querySelectorAll("[data-toast]").forEach((t, i) => {
    setTimeout(() => {
      t.classList.add("hide");
      setTimeout(() => t.remove(), 300);
    }, 3500 + i * 400);
  });

  // Flash-sale countdowns: <div data-countdown="ISO date">
  const pad = (n) => String(n).padStart(2, "0");
  document.querySelectorAll("[data-countdown]").forEach((el) => {
    const end = new Date(el.dataset.countdown).getTime();
    const segs = el.querySelectorAll(".seg");
    const tick = () => {
      let s = Math.max(0, Math.floor((end - Date.now()) / 1000));
      const h = Math.floor(s / 3600); s %= 3600;
      const m = Math.floor(s / 60); s %= 60;
      [h, m, s].forEach((v, i) => segs[i] && (segs[i].textContent = pad(v)));
    };
    tick();
    setInterval(tick, 1000);
  });

  // Quantity steppers: <div class="qty"><button data-step="-1"><input><button data-step="1">
  document.querySelectorAll(".qty").forEach((box) => {
    const input = box.querySelector("input");
    box.querySelectorAll("[data-step]").forEach((btn) =>
      btn.addEventListener("click", () => {
        const min = Number(input.min || 1);
        const max = Number(input.max || 99);
        const next = Math.min(max, Math.max(min, Number(input.value || 1) + Number(btn.dataset.step)));
        input.value = next;
        if (box.dataset.autosubmit !== undefined) box.closest("form").requestSubmit();
      })
    );
    if (box.dataset.autosubmit !== undefined) {
      input.addEventListener("change", () => box.closest("form").requestSubmit());
    }
  });

  // Horizontal rails with prev/next buttons
  document.querySelectorAll(".rail").forEach((rail) => {
    const track = rail.querySelector(".rail-track");
    const prev = rail.querySelector(".rail-btn.prev");
    const next = rail.querySelector(".rail-btn.next");
    const update = () => {
      if (!prev || !next) return;
      prev.hidden = track.scrollLeft <= 4;
      next.hidden = track.scrollLeft + track.clientWidth >= track.scrollWidth - 4;
    };
    const step = () => track.clientWidth * 0.8;
    prev?.addEventListener("click", () => track.scrollBy({ left: -step(), behavior: "smooth" }));
    next?.addEventListener("click", () => track.scrollBy({ left: step(), behavior: "smooth" }));
    track.addEventListener("scroll", update, { passive: true });
    window.addEventListener("resize", update);
    update();
  });

  // Live preview for the admin image picker
  const fileInput = document.querySelector("[data-image-input]");
  const preview = document.querySelector("[data-image-preview]");
  fileInput?.addEventListener("change", () => {
    const f = fileInput.files?.[0];
    if (f && preview) preview.src = URL.createObjectURL(f);
  });

  // Checkout: live delivery fee + total
  const co = document.querySelector("[data-checkout]");
  if (co) {
    const usd = (cents) => (cents / 100).toLocaleString("en-US", { style: "currency", currency: "USD" });
    co.querySelectorAll('input[name="delivery"]').forEach((r) =>
      r.addEventListener("change", () => {
        const fee = Number(co.dataset["fee" + (r.value === "door" ? "Door" : "Pickup")]);
        co.dataset.fee = fee;
        co.querySelector("[data-fee]").textContent = fee ? usd(fee) : "Free";
        updateTotal();
      })
    );
    // Trade-in credit comes off the total
    const updateTotal = () => {
      const fee = Number(co.dataset.fee ?? co.dataset[co.querySelector('input[name="delivery"]:checked')?.value === "pickup" ? "feePickup" : "feeDoor"]);
      const credit = Number(co.querySelector('input[name="trade_in"]:checked')?.dataset.credit || 0);
      const row = co.querySelector("[data-credit-row]");
      if (row) {
        row.hidden = !credit;
        row.querySelector("[data-credit-amount]").textContent = "−" + usd(credit);
      }
      co.querySelector("[data-total]").textContent = usd(Number(co.dataset.subtotal) + fee - credit);
    };
    co.querySelectorAll('input[name="trade_in"]').forEach((r) => r.addEventListener("change", updateTotal));
  }

  // Cancelling an order is final (stock goes back on sale), so ask first
  document.querySelectorAll("[data-confirm-cancel]").forEach((form) =>
    form.addEventListener("submit", (e) => {
      if (form.elements.status.value === "cancelled" &&
          !confirm("Cancel this order? Its items go back into stock and the order can't be reopened.")) e.preventDefault();
    })
  );

  // Copy bank account numbers
  document.querySelectorAll("[data-copy]").forEach((btn) =>
    btn.addEventListener("click", async () => {
      try {
        await navigator.clipboard.writeText(btn.dataset.copy);
        const label = btn.lastChild.textContent;
        btn.lastChild.textContent = " Copied";
        setTimeout(() => (btn.lastChild.textContent = label), 1600);
      } catch { /* clipboard blocked: the number is still visible to copy by hand */ }
    })
  );

  const money = (cents) => (cents / 100).toLocaleString("en-US", { style: "currency", currency: "USD" });

  // Delivery cut-off: "Order within 3 hr 12 min"
  document.querySelectorAll("[data-cutoff]").forEach((el) => {
    const end = new Date(el.dataset.cutoff).getTime();
    const tick = () => {
      const mins = Math.max(0, Math.floor((end - Date.now()) / 60000));
      const h = Math.floor(mins / 60);
      el.textContent = (h ? h + " hr " : "") + (mins % 60) + " min";
    };
    tick();
    setInterval(tick, 30000);
  });

  // "Deliver to" picker submits as soon as a state is chosen
  document.querySelectorAll("[data-autosubmit-select]").forEach((sel) =>
    sel.addEventListener("change", () => sel.form.requestSubmit())
  );

  // Product options: switch colour/storage in place (links still work without JS)
  const picker = document.querySelector("[data-variant-picker]");
  if (picker) {
    const variants = JSON.parse(picker.querySelector("[data-variants]").textContent);
    const ids = document.querySelectorAll("[data-v-id]");
    let current = variants.find((v) => String(v.id) === ids[0]?.value) || variants[0];
    const find = (colour, option) => variants.find((v) => v.colour === colour && v.option === option);
    const ofColour = (colour) => variants.filter((v) => v.colour === colour);
    const best = (list) => list.slice().sort((a, b) => (b.stock > 0) - (a.stock > 0) || a.price - b.price)[0];

    const render = (v) => {
      current = v;
      ids.forEach((i) => (i.value = v.id));
      const img = document.querySelector("[data-v-image]");
      if (img && img.getAttribute("src") !== v.image) img.src = v.image;
      document.querySelector("[data-v-price]").textContent = money(v.price);
      const off = v.old > v.price ? Math.round(((v.old - v.price) / v.old) * 100) : 0;
      const old = document.querySelector("[data-v-old]");
      const save = document.querySelector("[data-v-save]");
      const offPill = document.querySelector("[data-v-off]");
      old.hidden = save.hidden = offPill.hidden = !off;
      if (off) {
        old.textContent = money(v.old);
        save.textContent = "You save " + money(v.old - v.price);
        offPill.textContent = "-" + off + "%";
      }
      const stock = document.querySelector("[data-v-stock]");
      stock.className = "stock-note " + (v.stock === 0 ? "out" : v.stock <= 10 ? "low" : "ok");
      stock.querySelector("span").textContent = v.stock === 0 ? "Out of stock" : v.stock <= 10 ? `Only ${v.stock} left, order soon` : "In stock";
      const qty = document.querySelector("[data-v-qty]");
      qty.max = Math.max(1, v.stock);
      if (Number(qty.value) > v.stock) qty.value = Math.max(1, v.stock);
      document.querySelectorAll("[data-v-buy]").forEach((b) => (b.disabled = v.stock === 0));
      const name = picker.querySelector("[data-v-colour-name]");
      if (name) name.textContent = v.colour || "";

      picker.querySelectorAll("[data-colour]").forEach((a) => {
        a.setAttribute("aria-current", String(a.dataset.colour === v.colour));
        const target = find(a.dataset.colour, v.option) || best(ofColour(a.dataset.colour));
        a.href = target.url;
      });
      picker.querySelectorAll("[data-option]").forEach((el) => {
        const target = find(v.colour, el.dataset.option);
        el.setAttribute("aria-current", String(el.dataset.option === v.option));
        el.classList.toggle("is-none", !target);
        el.classList.toggle("is-out", !!target && target.stock === 0);
        el.querySelector("span").textContent = !target ? "Not in this colour" : target.stock > 0 ? money(target.price) : "Sold out";
        if (target) { el.href = target.url; el.removeAttribute("aria-disabled"); }
        else { el.removeAttribute("href"); el.setAttribute("aria-disabled", "true"); }
      });
      history.replaceState(null, "", v.url + location.hash);
    };

    picker.addEventListener("click", (e) => {
      const swatch = e.target.closest("[data-colour]");
      const option = e.target.closest("[data-option]");
      let next = null;
      if (swatch) next = find(swatch.dataset.colour, current.option) || best(ofColour(swatch.dataset.colour));
      else if (option) next = find(current.colour, option.dataset.option);
      if (swatch || option) e.preventDefault();
      if (next) render(next);
    });
  }

  // Gift finder: filter in place, keep counts honest
  const finder = document.querySelector("[data-gift-finder]");
  if (finder) {
    const items = [...finder.querySelectorAll("[data-gift]")];
    const groups = { for: finder.querySelector('[data-gift-group="for"]'), budget: finder.querySelector('[data-gift-group="budget"]') };
    const state = {
      for: groups.for.querySelector('[aria-pressed="true"]')?.dataset.value || "",
      budget: groups.budget.querySelector('[aria-pressed="true"]')?.dataset.value || "",
    };
    const band = (key) => {
      const chip = groups.budget.querySelector(`[data-value="${key}"]`);
      return key ? [Number(chip.dataset.min), chip.dataset.max ? Number(chip.dataset.max) : Infinity] : [0, Infinity];
    };
    const matches = (item, who, budget) => {
      const [min, max] = band(budget);
      const price = Number(item.dataset.price);
      return (!who || item.dataset.for.split(",").includes(who)) && price >= min && price < max;
    };
    const grid = finder.querySelector(".gift-grid");
    const update = () => {
      const hits = items.filter((i) => matches(i, state.for, state.budget));
      items.forEach((i) => (i.hidden = !hits.slice(0, 8).includes(i)));
      finder.querySelector("[data-gift-total]").textContent = hits.length;
      finder.querySelector("[data-gift-plural]").textContent = hits.length === 1 ? "" : "s";
      finder.querySelector("[data-gift-empty]").hidden = hits.length > 0;
      for (const [name, group] of Object.entries(groups)) {
        group.querySelectorAll("[data-value]").forEach((chip) => {
          const value = chip.dataset.value;
          chip.setAttribute("aria-pressed", String(value === state[name]));
          const n = items.filter((i) => matches(i, name === "for" ? value : state.for, name === "budget" ? value : state.budget)).length;
          chip.querySelector("[data-count]").textContent = n;
          chip.classList.toggle("is-empty", n === 0);
        });
      }
      const params = new URLSearchParams();
      if (state.for) params.set("for", state.for);
      if (state.budget) params.set("budget", state.budget);
      const all = finder.querySelector("[data-gift-all]");
      all.href = all.pathname + (params.toString() ? "?" + params : "");
      const surprise = finder.querySelector("[data-gift-surprise]");
      surprise.dataset.pool = JSON.stringify(hits.map((i) => i.dataset.href));
      grid.classList.remove("is-swapping");
      void grid.offsetWidth;
      grid.classList.add("is-swapping");
    };
    finder.addEventListener("click", (e) => {
      const chip = e.target.closest(".gift-chip");
      if (chip) {
        e.preventDefault();
        state[chip.closest("[data-gift-group]").dataset.giftGroup] = chip.dataset.value;
        update();
        const row = chip.parentElement;
        const left = chip.offsetLeft - row.offsetLeft;
        if (left < row.scrollLeft || left + chip.offsetWidth > row.scrollLeft + row.clientWidth) {
          row.scrollTo({ left: left - 24, behavior: matchMedia("(prefers-reduced-motion: reduce)").matches ? "auto" : "smooth" });
        }
        return;
      }
      const surprise = e.target.closest("[data-gift-surprise]");
      if (surprise && surprise.dataset.pool) {
        const pool = JSON.parse(surprise.dataset.pool);
        if (pool.length) { e.preventDefault(); location.href = pool[Math.floor(Math.random() * pool.length)]; }
      }
    });
    // Sideways chip rows: fade only the edge that has more chips behind it
    Object.values(groups).forEach((row) => {
      const edges = () => {
        const max = row.scrollWidth - row.clientWidth;
        row.classList.toggle("can-left", row.scrollLeft > 2);
        row.classList.toggle("can-right", row.scrollLeft < max - 2);
      };
      row.addEventListener("scroll", edges, { passive: true });
      new ResizeObserver(edges).observe(row);
      const on = row.querySelector('[aria-pressed="true"]');
      if (on && on.offsetLeft - row.offsetLeft + on.offsetWidth > row.clientWidth) row.scrollLeft = on.offsetLeft - row.offsetLeft - 24;
      edges();
    });
    finder.querySelector("[data-gift-surprise]").dataset.pool = JSON.stringify(items.filter((i) => matches(i, state.for, state.budget)).map((i) => i.dataset.href));
  }

  // Swap: live quote as the shopper describes their device
  const swap = document.querySelector("[data-swap]");
  if (swap) {
    const models = JSON.parse(swap.dataset.models);
    const factors = JSON.parse(swap.dataset.conditions);
    const select = swap.querySelector("[data-swap-model]");
    const storageBox = swap.querySelector("[data-swap-storages]");
    const groups = [...select.querySelectorAll("optgroup")];
    const condLabel = (key) => swap.querySelector(`input[name="condition"][value="${key}"]`).closest("label").querySelector("strong").textContent;

    const showKind = (kind) => {
      groups.forEach((g) => { g.hidden = g.dataset.kind !== kind; g.disabled = g.dataset.kind !== kind; });
      const model = models.find((m) => String(m.id) === select.value);
      if (!model || model.kind !== kind) select.value = models.find((m) => m.kind === kind)?.id ?? "";
    };
    const buildStorage = () => {
      const model = models.find((m) => String(m.id) === select.value);
      const chosen = swap.querySelector('input[name="storage"]:checked')?.value;
      storageBox.innerHTML = "";
      (model?.storages || []).forEach((s, i) => {
        const label = document.createElement("label");
        label.className = "option-pill option-radio";
        const input = Object.assign(document.createElement("input"), { type: "radio", name: "storage", value: s });
        input.checked = s === chosen || (i === 0 && !model.storages.includes(chosen));
        const strong = document.createElement("strong");
        strong.textContent = s;
        label.append(input, strong);
        storageBox.append(label);
      });
      swap.querySelector("[data-swap-storage-group]").hidden = !model?.storages.length;
    };
    const quote = () => {
      const model = models.find((m) => String(m.id) === select.value);
      if (!model) return;
      const storage = swap.querySelector('input[name="storage"]:checked')?.value || "";
      const steps = Math.max(0, model.storages.indexOf(storage));
      const cond = swap.querySelector('input[name="condition"]:checked')?.value || "good";
      const value = Math.floor((model.base * (1 + 0.1 * steps) * factors[cond]) / 500) * 500;
      swap.querySelector("[data-swap-estimate]").textContent = money(value);
      swap.querySelector("[data-swap-summary]").textContent = [model.name, storage, condLabel(cond)].filter(Boolean).join(" · ");
      const after = swap.querySelector("[data-swap-after]");
      if (after) after.textContent = money(Math.max(0, Number(swap.dataset.targetPrice) - value));
    };
    swap.addEventListener("change", (e) => {
      if (e.target.name === "kind") { showKind(e.target.value); buildStorage(); }
      if (e.target === select) buildStorage();
      quote();
    });
    showKind(swap.querySelector('input[name="kind"]:checked')?.value || "phone");
    quote();
  }

  // Confirm destructive actions
  document.querySelectorAll("[data-confirm]").forEach((form) =>
    form.addEventListener("submit", (e) => {
      if (!confirm(form.dataset.confirm)) e.preventDefault();
    })
  );
});
