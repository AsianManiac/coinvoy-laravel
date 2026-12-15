<?php

namespace Coinvoy\Laravel\Events;

/** Money was seen on the chain (not yet confirmed). Tell the customer you got it. */
class PaymentDetected extends PaymentEvent {}
