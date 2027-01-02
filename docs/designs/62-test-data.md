# 62 · Test data

Status: built (2026-11-10). PLAN items 380–385.

Agents and people try the shop out on the live site: a test customer, an order on account, an extension's
checkout. Each record they make looks like a sale. It was emailed (an order's confirmation, its status changes,
a welcome), took the next invoice number, issued real gift cards, went to webhooks and the tax service, and was
counted in the reports. Removing it then left a gap in the invoice series, which many countries do not allow.

## Decisions

**No email to an address no mail can reach.** The mailer is wrapped in a guard: an email to a name reserved for
examples and tests (RFC 2606 and 6761: `example.com`, `example.net`, `example.org`, and names ending `.test`,
`.example`, `.invalid`, `.localhost`) is not sent, logged, and answered as sent, so nothing retries or reports a
failure. The filter `orillacart_undeliverable_address` lets a site add its own, such as its QA domain. No
setting: no real customer can have such an address.

**A test mark on customers and orders.** `create_customer` and `create_order` take `test: true`, as does an
extension's `shop.orders.create`; every order of a test customer is a test order, from checkout too. The mark is
set when the record is made and never later, so a sale never becomes test data. The guard holds every email about
a test order (the shop's own copy too) and every email to a test customer, whatever the address.

**A test order is not a sale.** It takes no invoice or credit note, so the series has no gaps when it goes; it
issues no gift card (the card would be spendable money), and is not refunded as store credit or a gift card for
the same reason: the refund dialog does not offer it, and the server refuses it (`orillacart_refund_test_credit`,
review OC-004); a refund given back outside the shop is still recorded; webhooks and the tax service hear nothing of it; the
reports keep no facts of it, lifetime values leave it out, and an export leaves it out unless it asks
(`test=yes`). The orders list and the order and customer screens show a "Test" badge, and `test=yes|no` filters
the list. Extensions see `test` in the order map and decide for their own records.

**One call removes it.** `DELETE /test-data` (`remove_test_data`, asks first) removes every test order, an open
one cancelled first so its stock comes back, then every test customer's account and what the shop kept of them.
A test order goes with its refunds, and takes back credit it gave before OC-004 forbade that. One that has to stay
is told back in `held`, with why, and is not left cancelled: a refund still on its way at the provider, or credit
the customer has spent since, which the shop settles with them by hand. Its test customer stays with it, and the
rest still goes (review OC-005). A sale cannot be removed this way. `GET /test-data` counts what there is.

**In the admin (PLAN 1041, 2026-12-17).** The New order screen has "A test order", which sends `test: true` and
takes away the choice to email the customer; Status has a Test data card that counts (`GET /test-data`) and,
after asking, removes (`DELETE /test-data`). No screen makes a customer for the shop, so a test customer is
still made through the assistant, the API or an extension's test; their orders are test orders wherever placed.

**No test customers on a network of sites (2027-01-02).** A network's users are the network's, and who is added
to them is its rule: the shop's staff invite a customer, who proves the address by following the link. A test
customer's address takes no mail, so it could only ever be made past that rule. So `test: true` on a customer is
refused on a network (`orillacart_no_test_customers_on_a_network`), for staff, keys, extensions and the network's
administrators alike, and an extension's test that makes a customer fails there saying so. Test orders are as
everywhere: they need no account.

## Left out

A shop-wide "hold all mail" switch for a staging copy of a live site: a separate feature. Marking an existing
record as test data afterwards: it would let a sale leave the books.
