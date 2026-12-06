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