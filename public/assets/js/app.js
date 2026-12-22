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
        co.querySelector("[data-fee]").textContent = fee ? usd(fee) : "Free";
        co.querySelector("[data-total]").textContent = usd(Number(co.dataset.subtotal) + fee);
      })
    );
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

  // Confirm destructive actions
  document.querySelectorAll("[data-confirm]").forEach((form) =>
    form.addEventListener("submit", (e) => {
      if (!confirm(form.dataset.confirm)) e.preventDefault();
    })
  );
});
