// Script giao diện. Nạp từ file riêng kèm nonce, KHÔNG có script inline -> CSP chặn mọi script lạ (chống XSS).
// Mọi kiểm tra ở đây chỉ để tiện cho người dùng; máy chủ luôn kiểm tra lại toàn bộ dữ liệu.
(function () {
  "use strict";

  var $ = function (sel, root) { return (root || document).querySelector(sel); };
  var $$ = function (sel, root) { return Array.prototype.slice.call((root || document).querySelectorAll(sel)); };
  var ICONS = (function () {
    var use = $("svg.ic use");
    return use ? use.getAttribute("href").split("#")[0] : "";
  })();

  function csrfToken() {
    var m = $('meta[name="csrf-token"]');
    if (m) return m.getAttribute("content");
    var i = $('input[name="_token"]');
    return i ? i.value : "";
  }

  // ------------------------------------------------------------ Menu thả xuống
  $$("[data-dropdown]").forEach(function (btn) {
    btn.setAttribute("aria-haspopup", "true");
    btn.setAttribute("aria-expanded", "false");
    btn.addEventListener("click", function (e) {
      e.stopPropagation();
      var dd = btn.closest(".dropdown");
      var open = !dd.classList.contains("open");
      $$(".dropdown.open").forEach(function (d) { d.classList.remove("open"); });
      dd.classList.toggle("open", open);
      btn.setAttribute("aria-expanded", String(open));
    });
  });
  document.addEventListener("click", function (e) {
    $$(".dropdown.open").forEach(function (d) { if (!d.contains(e.target)) d.classList.remove("open"); });
  });
  document.addEventListener("keydown", function (e) {
    if (e.key === "Escape") $$(".dropdown.open").forEach(function (d) { d.classList.remove("open"); });
  });

  // ------------------------------------------------------------ Menu danh mục trên điện thoại
  $$("[data-menu-toggle]").forEach(function (btn) {
    btn.addEventListener("click", function (e) {
      e.stopPropagation();
      var m = $("[data-menu]");
      if (m) m.classList.toggle("open");
    });
  });
  document.addEventListener("click", function (e) {
    var m = $(".adm-side.open");
    if (m && !m.contains(e.target)) m.classList.remove("open");
  });

  // ------------------------------------------------------------ Hiện / ẩn mật khẩu
  $$("[data-toggle-password]").forEach(function (btn) {
    btn.addEventListener("click", function () {
      var input = btn.parentNode.querySelector("input");
      var show = input.type === "password";
      input.type = show ? "text" : "password";
      btn.setAttribute("aria-label", show ? "Ẩn mật khẩu" : "Hiện mật khẩu");
      var use = btn.querySelector("use");
      if (use && ICONS) use.setAttribute("href", ICONS + (show ? "#i-eye-off" : "#i-eye"));
    });
  });

  // ------------------------------------------------------------ Thanh đo độ mạnh mật khẩu
  $$("[data-pw-meter]").forEach(function (meter) {
    var field = meter.previousElementSibling;
    var input = field && field.querySelector('input[type="password"]');
    var bar = meter.querySelector("span");
    if (!input) return;
    var colors = ["#dc2626", "#dc2626", "#f59e0b", "#eab308", "#16a34a", "#047857"];
    input.addEventListener("input", function () {
      var v = input.value, s = 0;
      if (v.length >= 10) s++;
      if (v.length >= 14) s++;
      if (/[a-z]/.test(v) && /[A-Z]/.test(v)) s++;
      if (/\d/.test(v)) s++;
      if (/[^A-Za-z0-9]/.test(v)) s++;
      if (!v) s = 0;
      bar.style.width = (s / 5 * 100) + "%";
      bar.style.background = colors[s];
    });
  });

  // ------------------------------------------------------------ Tăng / giảm số lượng
  $$("[data-qty]").forEach(function (box) {
    var input = box.querySelector("input");
    $$("[data-step]", box).forEach(function (b) {
      b.addEventListener("click", function () {
        var min = parseInt(input.min || "1", 10), max = parseInt(input.max || "10", 10);
        var v = (parseInt(input.value, 10) || min) + parseInt(b.getAttribute("data-step"), 10);
        input.value = Math.max(min, Math.min(max, v));
        input.dispatchEvent(new Event("change", { bubbles: true }));
      });
    });
  });

  // ------------------------------------------------------------ Thư viện ảnh sản phẩm
  $$("[data-gallery]").forEach(function (g) {
    var main = $("[data-main]", g);
    $$(".pd-thumbs button", g).forEach(function (t) {
      t.addEventListener("click", function () {
        if (main) main.src = t.getAttribute("data-src");
        $$(".pd-thumbs button", g).forEach(function (x) { x.classList.remove("active"); });
        t.classList.add("active");
      });
    });
  });

  // ------------------------------------------------------------ Chọn tỉnh / thành -> phường / xã
  var addressData = null;
  function loadAddress(url) {
    if (!addressData) {
      addressData = fetch(url, { credentials: "same-origin" }).then(function (r) { return r.json(); });
    }
    return addressData;
  }
  $$("[data-address]").forEach(function (wrap) {
    var prov = $("[data-province]", wrap), ward = $("[data-ward]", wrap);
    if (!prov || !ward) return;
    function fill(selected) {
      var code = prov.value;
      ward.disabled = !code;
      if (!code) {
        ward.innerHTML = '<option value="">Chọn phường / xã</option>';
        return;
      }
      loadAddress(wrap.getAttribute("data-src")).then(function (d) {
        var rows = d.wards[code] || [];
        var frag = document.createDocumentFragment();
        var first = document.createElement("option");
        first.value = ""; first.textContent = "Chọn phường / xã";
        frag.appendChild(first);
        rows.forEach(function (r) {
          var o = document.createElement("option");
          o.value = r[0]; o.textContent = r[1];
          if (r[0] === selected) o.selected = true;
          frag.appendChild(o);
        });
        ward.innerHTML = "";
        ward.appendChild(frag);
      });
    }
    prov.addEventListener("change", function () { fill(""); });
    if (!prov.value) ward.disabled = true;
    else if (ward.options.length <= 1) fill(ward.getAttribute("data-selected") || "");
  });

  // ------------------------------------------------------------ Sao chép
  $$("[data-copy]").forEach(function (btn) {
    btn.addEventListener("click", function () {
      var text = btn.getAttribute("data-copy");
      var done = function () {
        btn.classList.add("copied");
        var old = btn.getAttribute("title");
        btn.setAttribute("title", "Đã sao chép");
        setTimeout(function () { btn.classList.remove("copied"); btn.setAttribute("title", old || "Sao chép"); }, 1600);
      };
      if (navigator.clipboard && window.isSecureContext) {
        navigator.clipboard.writeText(text).then(done);
      } else {
        var ta = document.createElement("textarea");
        ta.value = text; ta.style.position = "fixed"; ta.style.opacity = "0";
        document.body.appendChild(ta); ta.select();
        try { document.execCommand("copy"); done(); } catch (e) { /* bỏ qua */ }
        document.body.removeChild(ta);
      }
    });
  });

  // ------------------------------------------------------------ Hỏi lại trước thao tác quan trọng
  document.addEventListener("click", function (e) {
    var el = e.target.closest("[data-confirm]");
    if (el && !window.confirm(el.getAttribute("data-confirm"))) {
      e.preventDefault();
      e.stopPropagation();
    }
  }, true);

  // ------------------------------------------------------------ Ô chọn ảnh tải lên
  $$(".dropzone input[type=file]").forEach(function (input) {
    input.addEventListener("change", function () {
      var n = input.files ? input.files.length : 0;
      var dz = input.closest(".dropzone");
      if (n) dz.setAttribute("data-files", "Đã chọn " + n + " ảnh");
      else dz.removeAttribute("data-files");
    });
  });

  // ------------------------------------------------------------ Khóa bảo mật (WebAuthn / passkey)
  function b64urlToBuf(s) {
    s = s.replace(/-/g, "+").replace(/_/g, "/");
    while (s.length % 4) s += "=";
    var bin = atob(s), buf = new Uint8Array(bin.length);
    for (var i = 0; i < bin.length; i++) buf[i] = bin.charCodeAt(i);
    return buf.buffer;
  }
  function bufToB64url(buf) {
    var bytes = new Uint8Array(buf), bin = "";
    for (var i = 0; i < bytes.length; i++) bin += String.fromCharCode(bytes[i]);
    return btoa(bin).replace(/\+/g, "-").replace(/\//g, "_").replace(/=+$/, "");
  }
  function postJSON(url, data) {
    return fetch(url, {
      method: "POST", credentials: "same-origin",
      // Laravel chỉ đọc header X-CSRF-TOKEN / X-XSRF-TOKEN (tên header kiểu Flask-WTF bị bỏ qua -> 419).
      headers: { "Content-Type": "application/json", "Accept": "application/json", "X-CSRF-TOKEN": csrfToken() },
      body: JSON.stringify(data || {})
    }).then(function (r) {
      return r.json().catch(function () { return {}; }).then(function (j) {
        if (!r.ok) throw new Error(j.error || "Có lỗi xảy ra, vui lòng thử lại.");
        return j;
      });
    });
  }
  function showError(btn, msg) {
    var box = btn.parentNode.querySelector("[data-passkey-error]");
    if (box) { box.textContent = msg; box.hidden = false; }
  }
  function friendly(err) {
    if (err && err.name === "NotAllowedError") return "Bạn đã hủy hoặc hết thời gian xác nhận trên thiết bị.";
    if (err && err.name === "InvalidStateError") return "Khóa bảo mật này đã được đăng ký cho tài khoản.";
    if (err && err.name === "SecurityError") return "Trình duyệt chặn khóa bảo mật trên địa chỉ này. Hãy mở trang bằng tên miền chính thức (ví dụ http://localhost:5000).";
    return (err && err.message) || "Không dùng được khóa bảo mật.";
  }
  function supported(btn) {
    if (window.PublicKeyCredential && navigator.credentials) return true;
    showError(btn, "Trình duyệt này chưa hỗ trợ khóa bảo mật. Hãy dùng Chrome, Edge, Safari hoặc Firefox bản mới.");
    return false;
  }

  $$("[data-passkey-register]").forEach(function (btn) {
    btn.addEventListener("click", function () {
      if (!supported(btn)) return;
      var nameInput = $("[data-passkey-name]");
      var pwInput = $("[data-passkey-password]");
      btn.disabled = true;
      postJSON(btn.getAttribute("data-begin"), { password: pwInput ? pwInput.value : "" }).then(function (o) {
        if (pwInput) pwInput.value = "";
        o.challenge = b64urlToBuf(o.challenge);
        o.user.id = b64urlToBuf(o.user.id);
        (o.excludeCredentials || []).forEach(function (c) { c.id = b64urlToBuf(c.id); });
        return navigator.credentials.create({ publicKey: o });
      }).then(function (cred) {
        var r = cred.response;
        return postJSON(btn.getAttribute("data-finish"), {
          name: nameInput ? nameInput.value : "",
          credential: {
            id: cred.id, rawId: bufToB64url(cred.rawId), type: cred.type,
            response: {
              clientDataJSON: bufToB64url(r.clientDataJSON),
              attestationObject: bufToB64url(r.attestationObject),
              transports: r.getTransports ? r.getTransports() : []
            },
            clientExtensionResults: cred.getClientExtensionResults ? cred.getClientExtensionResults() : {}
          }
        });
      }).then(function (res) {
        window.location.href = res.redirect || window.location.href;
      }).catch(function (err) {
        showError(btn, friendly(err));
        btn.disabled = false;
      });
    });
  });

  $$("[data-passkey-login]").forEach(function (btn) {
    btn.addEventListener("click", function () {
      if (!supported(btn)) return;
      btn.disabled = true;
      postJSON(btn.getAttribute("data-begin")).then(function (o) {
        o.challenge = b64urlToBuf(o.challenge);
        (o.allowCredentials || []).forEach(function (c) { c.id = b64urlToBuf(c.id); });
        return navigator.credentials.get({ publicKey: o });
      }).then(function (cred) {
        var r = cred.response;
        return postJSON(btn.getAttribute("data-finish"), {
          credential: {
            id: cred.id, rawId: bufToB64url(cred.rawId), type: cred.type,
            response: {
              clientDataJSON: bufToB64url(r.clientDataJSON),
              authenticatorData: bufToB64url(r.authenticatorData),
              signature: bufToB64url(r.signature),
              userHandle: r.userHandle ? bufToB64url(r.userHandle) : null
            },
            clientExtensionResults: cred.getClientExtensionResults ? cred.getClientExtensionResults() : {}
          }
        });
      }).then(function (res) {
        window.location.href = res.redirect || "/";
      }).catch(function (err) {
        showError(btn, friendly(err));
        btn.disabled = false;
      });
    });
  });
})();
