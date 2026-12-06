use std::{BTreeMap, HashMap, VecDeque};

pub type Cents = i64;

#[derive(Debug, Clone, Copy, PartialEq, Eq)]
pub enum Side{
    bid, ask,
}

impl Side {
    pub fn as_str(&self) -> &'static_str {
        match self {
            Side::bid => "bid",
            Side::ask => "ask",
        }
    }

    pub fn parse(s: &str) -> Option<Self> {
        match s {
            "bid" => Some(Side::bid),
            "ask" => Some(Side::ask),
            _ => None,
        }
    }
}

#[derive(Debug, Clone)]
struct Resting {
    order_id = i64,
    user_id = i64,
    remaining = i64,
}

#[derive(Debug, Clone, PartialEq, Eq)]
pub struct Fill{
    pub bid_order_id: i64,
    pub ask_order_id: i64,
    pub bid_user_id: i64,
    pub ask_user_id: i64,
    pub maker_order_id: i64,
    pub maker_remaining: i64,
    pub price: Cents,
    pub quantity: i64,
}

#[derive(Debug, Default)]
pub struct Outcome {
    pub fills: Vec<Fill>,

    pub remaining: i64,
    
    pub rested: bool,

    pub self_trade_stop: bool,

}

#[derive(Debug, PartialEq, Eq)]
pub enum CancelResult {
    NotFound,
    NotOwner,
    Cancelled { remaining: i64},
   
}

#[derive(Default)]
pub struct OrderBook {
    bids: BTreeMap<Cents, VecDeque<Resting>>,
    asks: BTreeMap<Cents, VecDeque<Resting>>,
    order_id_to_price: HashMap<i64, Cents>,
    order_id_to_side: HashMap<i64, Side>,
}

impl OrderBook {
    pub fn best_bid(&self) -> Option<Cents> {
        self.bids.keys().next_back().copied()
    }

    pub fn best_ask(&self) -> Option<Cents> {
        self.asks.keys().next().copied()
    }

    pub fn crossed(&self) -> bool {
        match!(self.best_bid(), self.best_ask(), (Some(bid), Some(ask)) if bid >= ask)
    }

    pub fn rest(&mut self, side: Side, order_id: i64, user_id: i64, price: Cents, remaining: i64) {
        if remaining <= 0 {
            return;
        }

        let levels = match side {
            Side::Bid => &mut self.bids,
            Side::Ask => &mut self.asks,
        };
        levels
            .entry(price)
            .or_default()
            .push_back(Resting { order_id, user_id, remaining });
        self.index.insert(order_id, (side, price));
        
    }

     pub fn submit(
        &mut self, side: Side,
        order_id: i64, user_id: i64,
        price: Cents, quantity: i64,
        allow_self_trade: bool,
    ) -> Outcome {
        let mut out = Outcome { remaining: quantity, ..Outcome::default() };

        while out.remaining > 0 {
            let best = match side {
                Side::Bid => self.best_ask(),
                Side::Ask => self.best_bid(),
            };
            let Some(level_price) = best else { break };
            let crosses = match side {
                Side::Bid => level_price <= price,
                Side::Ask => level_price >= price,
            };
            if !crosses {
                break;
            }

            let opposite = match side {
                Side::Bid => &mut self.asks,
                Side::Ask => &mut self.bids,
            };
            let Some(level) = opposite.get_mut(&level_price) else { break };

            while out.remaining > 0 {
                let Some(maker) = level.front_mut() else { break };
                if maker.user_id == user_id && !allow_self_trade {
                    out.self_trade_stop = true;
                    break;
                }

                let qty = out.remaining.min(maker.remaining);
                maker.remaining -= qty;
                out.remaining -= qty;

                let (bid_order_id, ask_order_id, bid_user_id, ask_user_id) = match side {
                    Side::Bid => (order_id, maker.order_id, user_id, maker.user_id),
                    Side::Ask => (maker.order_id, order_id, maker.user_id, user_id),
                };
                out.fills.push(Fill {
                    bid_order_id,
                    ask_order_id,
                    bid_user_id,
                    ask_user_id,
                    maker_order_id: maker.order_id,
                    maker_remaining: maker.remaining,
                    price: level_price,
                    quantity: qty,
                });

                if maker.remaining == 0 {
                    let done = maker.order_id;
                    level.pop_front();
                    self.index.remove(&done);
                }
            }

            if level.is_empty() {
                opposite.remove(&level_price);
            }
            if out.self_trade_stop {
                break;
            }
        }

        if out.remaining > 0 && !out.self_trade_stop {
            self.rest(side, order_id, user_id, price, out.remaining);
            out.rested = true;
        }
        out
    }
     pub fn cancel(&mut self, order_id: i64, user_id: i64) -> CancelResult {
        let Some(&(side, price)) = self.index.get(&order_id) else {
            return CancelResult::NotFound;
        };
        let levels = match side {
            Side::Bid => &mut self.bids,
            Side::Ask => &mut self.asks,
        };
        let Some(level) = levels.get_mut(&price) else {
            self.index.remove(&order_id);
            return CancelResult::NotFound;
        };
        let Some(pos) = level.iter().position(|r| r.order_id == order_id) else {
            self.index.remove(&order_id);
            return CancelResult::NotFound;
        };
        if level[pos].user_id != user_id {
            return CancelResult::NotOwner;
        }
        let remaining = level.remove(pos).map(|r| r.remaining).unwrap_or(0);
        if level.is_empty() {
            levels.remove(&price);
        }
        self.index.remove(&order_id);
        CancelResult::Cancelled { remaining }
    }
}
