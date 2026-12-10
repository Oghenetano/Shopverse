# ShopVerse Security Audit

**Application:** ShopVerse — a PHP/MySQL e-commerce application with Paystack payment integration, designed and built by the author.
**Author:** Tanos
**Date:** December 2026
**Scope:** Authorized self-assessment of a locally-hosted instance, conducted as part of a structured web application security review covering SQL injection, cross-site scripting (XSS), broken access control, and brute-force protection.

## Summary

| # | Area | Vulnerability class | Result |
|---|------|---------------------|--------|
| 1 | Product search | SQL Injection | Not vulnerable |
| 2 | Login | SQL Injection | Not vulnerable |
| 3 | Profile name field | XSS | Not vulnerable |
| 4 | Contact form | XSS | Inconclusive — follow-up required |
| 5 | Order confirmation | Broken access control (IDOR) | Not vulnerable |
| 6 | Login | Brute-force protection | Present and effective |

**5 of 6 checks confirmed no vulnerability. 1 check is inconclusive pending admin-panel access.**

![ShopVerse storefront](screenshots/shopverse-storefront.png)

## Methodology

Testing was performed against a local instance of the application, owned and operated by the author. Requests were inspected and, where necessary, modified using Burp Suite Community Edition's intercepting proxy to bypass client-side validation and test server-side handling directly.

---

## Finding 1: Product search — SQL Injection

**Test:** Submitted `' OR 1=1--` and a standalone `'` as search terms.

**Result:** Both returned a standard "0 products" response with no database error or data disclosure.

**Impact if exploitable:** An attacker could have bypassed search filtering to enumerate the full product catalog, including unpublished or restricted items, or used the same entry point to pivot toward extracting data from other tables.

**Conclusion:** Not vulnerable. Input is handled safely, consistent with parameterized queries.

---

## Finding 2: Login — SQL Injection

**Test:** Submitted `' OR 1=1--` as the email value, first directly (blocked by client-side email format validation) and then via an intercepted and modified request in Burp Suite to bypass that validation.

**Result:** The server consistently returned a standard validation error ("Enter your email and password") with no authentication bypass.

![Login form rejecting SQL injection attempt](screenshots/login-sqli-rejected.png)

**Impact if exploitable:** A successful injection here would have allowed full authentication bypass, granting access to any account, including administrative ones, without valid credentials.

**Conclusion:** Not vulnerable.

---

## Finding 3: Profile name field — Cross-Site Scripting

**Test:** Set the account's first name field to `<script>alert(1)</script>`.

**Result:** The "Welcome back" greeting rendered the value as literal text; no script execution occurred.

**Impact if exploitable:** Stored XSS in a frequently-rendered field like a display name would allow an attacker to execute arbitrary JavaScript in the browser of any user viewing a page where that name appears, enabling session hijacking or credential theft.

**Conclusion:** Not vulnerable. Output is escaped prior to rendering.

---

## Finding 4: Contact form — Cross-Site Scripting (inconclusive)

**Test:** Submitted `<script>alert(1)</script>` as the sender name on the public contact form.

**Result:** No execution occurred on the public-facing confirmation page, and the value is not echoed back to the sender.

**Limitation:** Admin-side rendering of submitted messages was out of scope for this assessment due to lack of administrative access. Whether the stored value is escaped when displayed to staff could not be verified.

**Impact if exploitable:** If unescaped in the admin view, this would constitute stored XSS targeting administrative users specifically, a higher-value target than a typical visitor.

**Recommendation:** Verify output escaping in the admin message-review interface before this field is considered fully assessed.

---

## Finding 5: Order confirmation — Broken Access Control (IDOR)

**Test:** After placing a legitimate order, attempted to access other orders by altering the order reference in the URL, and attempted to load a known valid order reference while logged out.

**Result:** Guessed references returned a 404 response. The logged-out request was redirected to a login prompt.

**Impact if exploitable:** Insecure direct object reference on order data would have exposed customer names, addresses, and purchase details across all orders to any authenticated (or even