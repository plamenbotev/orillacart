# Solution 3. Free shipping from an amount

**The need:** orders over an amount ship free, and shoppers below it are told how close they are. The second
half is what makes the first pay for itself.

## The ways

| Way | Where | Tells the shopper how far they are | Limits |
| --- | --- | --- | --- |
| **A shipping rate at 0 from an order value** | **Settings › Shipping** | With the **Free shipping progress** block | By region, weight, shipping class |
| **An automatic discount: free shipping** | **Marketing › Automatic discounts** | With the **Promotion progress** block, and in the cart | By products, categories, brands, dates, country, first orders |
| **A coupon: free shipping** | **Marketing › Coupons** | No: only those with the code know | The same, plus uses per customer |

## What we recommend

**A shipping rate at 0, for the ordinary case.** Free shipping "over 50, in our own country, for parcels up
to 20 kg" is a fact about shipping, and it belongs with the rates: it is limited by exactly the things a rate
knows, and it is there for every order without a rule to maintain.

**An automatic discount, when the offer is marketing:** this month only, only for one category, only for a
first order. It has dates and it ends by itself.

**A coupon, when it is a favour** to particular people.

Do not use two of these for the same offer. They would each be right, and the totals would confuse you both.

## Steps: the shipping rate

1. **Settings › Shipping**, open your carrier, **Add a rate**.
2. **Rate name**: *Free shipping*. **Price**: 0.
3. **Ships to**: the countries it holds for.
4. **Limit › Order value › From**: the amount, such as 50.
5. If heavy parcels should still pay: **Limit › Weight › To**: such as 20.
6. On the ordinary rate, set **Order value › To** to the same amount, so that the two do not both apply.
   (If you leave both, checkout offers both and the shopper picks the free one; tidy, but not necessary.)
7. Add the **Free shipping progress** block to the cart page. It says how much more the cart needs, with a
   bar, or that it ships free. It shows nothing while no rate would ship free.

## Steps: the automatic discount

1. **Marketing › Automatic discounts › Add an automatic discount.**
2. **Description**: what the shopper will read, such as *Free delivery over 50*.
3. **Discount**: **Free shipping**.
4. **Smallest order (before tax)**: 50. Add **Starts** and **Ends** for a campaign.
5. Tick **Show to shoppers**.
6. Add the **Promotion progress** block to the cart page.

## Check it works

- A cart just under the amount: shipping is charged, and the block says how much is missing.
- Add one item: shipping is free, and the block says so.
- An address outside the region: the ordinary price, and no promise.
- A heavy cart over the weight limit, if you set one: the ordinary price.

## Choosing the amount

Look at **Reports › Overview › Average order**. An amount a little above it moves many orders up; one far
above it moves none. Start about a fifth above your average order, and look again after a month: the average
should have risen. If it has not, the amount is too high to be reached or too low to matter.

Remember what free shipping costs you. It is the carrier's price times the orders that now cross the line,
less the margin on what they added to get there.
