(() => {
  const api = window.HotelBooking?.api;
  if (!api) return;
  const el = (tag, text = "") => {
    const n = document.createElement(tag);
    n.textContent = text;
    return n;
  };
  const call = async (path, options = {}) => {
    const r = await fetch(api + path, options),
      d = await r.json().catch(() => ({}));
    if (!r.ok) throw Error(d.message || "Không thể kết nối KiotViet.");
    return d;
  };
  document.querySelectorAll("[data-hotel-booking]").forEach(async (root) => {
    const form = root.querySelector("form"),
      out = root.querySelector(".hotel-booking__results"),
      cartBox = root.querySelector(".hotel-booking__cart"),
      count = cartBox.querySelector("span"),
      book = cartBox.querySelector("button"),
      cart = new Map(),
      input = form.elements.branchId,
      select = el("select");
    select.name = "branchId";
    select.required = true;
    input.replaceWith(select);
    const refresh = () => {
      count.textContent = [...cart.values()].reduce(
        (s, x) => s + x.quantity,
        0,
      );
      book.disabled = cart.size === 0;
    };
    try {
      const d = await call("/branches");
      select.append(el("option", "Chọn chi nhánh"));
      select.options[0].value = "";
      (d.data || []).forEach((x) => {
        const o = el("option", x.branchName || x.name || x.id);
        o.value = x.id;
        select.append(o);
      });
    } catch (e) {
      select.append(el("option", e.message));
      select.disabled = true;
    }
    form.addEventListener("submit", async (e) => {
      e.preventDefault();
      cart.clear();
      refresh();
      out.textContent = "Đang tải hạng phòng…";
      try {
        const d = await call(
          "/availability?" + new URLSearchParams(new FormData(form)),
        );
        out.replaceChildren();
        (d.data || []).forEach((room) => {
          const card = el("article");
          card.append(
            el("h3", room.name || "Hạng phòng"),
            el(
              "p",
              `Còn ${room.totalAvailableRoom || 0} phòng · ${Number(room.basePrice || 0).toLocaleString("vi-VN")}đ`,
            ),
          );
          const b = el("button", "Thêm");
          b.type = "button";
          b.disabled = !(room.totalAvailableRoom > 0);
          b.onclick = () => {
            const item = cart.get(room.id) || {
              id: room.id,
              quantity: 0,
              note: "",
            };
            if (item.quantity < room.totalAvailableRoom) {
              item.quantity++;
              cart.set(room.id, item);
              refresh();
            }
          };
          card.append(b);
          out.append(card);
        });
        if (!out.children.length)
          out.append(el("p", "Không có hạng phòng phù hợp."));
      } catch (err) {
        out.textContent = err.message;
      }
    });
    book.onclick = async () => {
      const phone = prompt("Số điện thoại (bắt buộc):");
      if (!phone) return;
      const data = Object.fromEntries(new FormData(form));
      data.phone = phone;
      data.roomClasses = [...cart.values()];
      data.adultQuantity = 0;
      data.childQuantity = 0;
      book.disabled = true;
      try {
        await call("/bookings", {
          method: "POST",
          headers: { "Content-Type": "application/json" },
          body: JSON.stringify(data),
        });
        cart.clear();
        refresh();
        out.replaceChildren(el("p", "Đặt phòng thành công."));
      } catch (e) {
        alert(e.message);
      } finally {
        refresh();
      }
    };
  });
})();
